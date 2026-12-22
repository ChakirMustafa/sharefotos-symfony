<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Critique;
use App\Entity\CritiqueRequest;
use App\Entity\Photo;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Critiche tra pari: chiedere una critica costa crediti, darne una ne fa
 * guadagnare uno, essere giudicata utile porta un bonus. Rispecchia
 * src/services/critiques.ts.
 */
final class Critiques
{
    /** Costo in crediti di una richiesta, per chi non ha un piano a pagamento. */
    public const COST = 2;

    /** Lunghezza minima complessiva dei due campi di una critica. */
    public const MIN_LENGTH = 40;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly Tracker $tracker,
        private readonly Billing $billing,
    ) {
    }

    /** Costo per l'utente indicato: 1 credito per chi ha un piano a pagamento. */
    public function cost(User $user): int
    {
        return $this->billing->isPaid($user) ? 1 : self::COST;
    }

    /**
     * Chiede una critica per una propria foto: scala i crediti e mette la foto
     * in coda per i revisori.
     *
     * @return string|null chiave di traduzione dell'errore, o null se riuscito
     */
    public function request(User $user, Photo $photo, ?string $question): ?string
    {
        if (!$photo->getUser()->getId()->equals($user->getId())) {
            return 'error.photo_not_found';
        }
        $requests = $this->em->getRepository(CritiqueRequest::class);
        if ($requests->count(['photo' => $photo, 'status' => 'OPEN']) > 0) {
            return 'critique.already_open';
        }
        $cost = $this->cost($user);
        if ($user->getCritiqueCredits() < $cost) {
            return 'critique.no_credits';
        }

        $user->setCritiqueCredits($user->getCritiqueCredits() - $cost);
        // I revisori devono poter vedere la foto
        $photo->setVisibility('PUBLIC');

        $request = (new CritiqueRequest())->setPhoto($photo)->setRequester($user);
        $text = trim((string) $question);
        if ('' !== $text) {
            $request->setQuestion(mb_substr($text, 0, 300));
        }
        $this->em->persist($request);
        $this->em->flush();
        $this->tracker->track('critique_requested', $user);

        return null;
    }

    /**
     * Scrive una critica a una richiesta aperta: guadagna un credito e, se e'
     * l'ultima attesa, chiude la richiesta.
     *
     * @return string|null chiave di traduzione dell'errore, o null se riuscito
     */
    public function submit(User $author, string $requestId, string $works, string $tryNext, string $lang, bool $aiAssisted): ?string
    {
        $request = $this->findRequest($requestId);
        $works = trim($works);
        $tryNext = trim($tryNext);

        if (null === $request || $request->getRequester()->getId()->equals($author->getId()) || 'OPEN' !== $request->getStatus()) {
            return 'critique.not_available';
        }
        if ('' === $works || '' === $tryNext || mb_strlen($works.$tryNext) < self::MIN_LENGTH) {
            return 'critique.too_short';
        }

        $critiques = $this->em->getRepository(Critique::class);
        if ($critiques->count(['request' => $request, 'author' => $author]) > 0) {
            return 'critique.already_given';
        }

        $critique = (new Critique())
            ->setRequest($request)
            ->setAuthor($author)
            ->setWorks(mb_substr($works, 0, 1500))
            ->setTryNext(mb_substr($tryNext, 0, 1500))
            ->setLang($lang)
            ->setAiAssisted($aiAssisted);

        $author->setCritiqueCredits($author->getCritiqueCredits() + 1);
        if ($critiques->count(['request' => $request]) + 1 >= $request->getWanted()) {
            $request->setStatus('DONE');
        }
        $this->em->persist($critique);
        $this->em->flush();

        $this->notifier->notify($request->getRequester(), 'critique', $author, $request->getPhoto());
        $this->tracker->track('critique_given', $author, ['ai' => $aiAssisted]);

        return null;
    }

    /**
     * Il richiedente valuta una critica ricevuta. Una critica utile porta un
     * credito e un punto karma all'autore; la valutazione si esprime una volta.
     */
    public function rate(User $requester, string $critiqueId, bool $helpful): void
    {
        $critique = $this->find($critiqueId);
        if (null === $critique
            || !$critique->getRequest()->getRequester()->getId()->equals($requester->getId())
            || null !== $critique->isHelpful()
        ) {
            return;
        }

        $critique->setHelpful($helpful);
        if (!$helpful) {
            $this->em->flush();

            return;
        }

        $author = $critique->getAuthor();
        $author->setKarma($author->getKarma() + 1);
        $author->setCritiqueCredits($author->getCritiqueCredits() + 1);
        $this->em->flush();

        $this->notifier->notify($author, 'critique_rated', $requester, $critique->getRequest()->getPhoto());
    }

    /**
     * Richieste aperte che l'utente puo' ancora recensire: prima quelle con
     * meno critiche, poi le piu' vecchie.
     *
     * @return list<array{request: CritiqueRequest, given: int}>
     */
    public function queue(User $user, int $limit = 20): array
    {
        /** @var list<CritiqueRequest> $rows */
        $rows = $this->em->createQuery(
            'SELECT r, p, u FROM App\Entity\CritiqueRequest r'
            .' JOIN r.photo p JOIN r.requester u'
            .' WHERE r.status = :open AND r.requester <> :me AND p.hidden = false'
            .' AND NOT EXISTS (SELECT c.id FROM App\Entity\Critique c WHERE c.request = r AND c.author = :me)'
            .' ORDER BY r.createdAt ASC'
        )->setParameter('open', 'OPEN')->setParameter('me', $user)->getResult();

        $critiques = $this->em->getRepository(Critique::class);
        $items = [];
        foreach ($rows as $row) {
            $items[] = ['request' => $row, 'given' => $critiques->count(['request' => $row])];
        }
        usort($items, static fn (array $a, array $b): int => $a['given'] <=> $b['given']);

        return \array_slice($items, 0, $limit);
    }

    /**
     * Le richieste di critica fatte dall'utente, dalla piu' recente.
     *
     * @return list<CritiqueRequest>
     */
    public function myRequests(User $user): array
    {
        return $this->em->getRepository(CritiqueRequest::class)->findBy(['requester' => $user], ['createdAt' => 'DESC']);
    }

    /**
     * Critiche ricevute dall'utente, dalla piu' recente.
     *
     * @return list<Critique>
     */
    public function received(User $user, int $limit = 20): array
    {
        return $this->em->createQuery(
            'SELECT c, a, r, p FROM App\Entity\Critique c'
            .' JOIN c.author a JOIN c.request r JOIN r.photo p'
            .' WHERE r.requester = :me ORDER BY c.createdAt DESC'
        )->setParameter('me', $user)->setMaxResults($limit)->getResult();
    }

    /**
     * Foto dell'utente candidabili a una richiesta: pubbliche e fuori serie.
     *
     * @return list<Photo>
     */
    public function myPhotos(User $user, int $limit = 30): array
    {
        return $this->em->createQuery(
            'SELECT p FROM App\Entity\Photo p'
            .' WHERE p.user = :me AND p.hidden = false AND p.series IS NULL ORDER BY p.createdAt DESC'
        )->setParameter('me', $user)->setMaxResults($limit)->getResult();
    }

    /**
     * Le critiche gia' scritte su una foto, in ordine cronologico.
     *
     * @return list<Critique>
     */
    public function forPhoto(Photo $photo): array
    {
        return $this->em->createQuery(
            'SELECT c, a, r, p FROM App\Entity\Critique c'
            .' JOIN c.author a JOIN c.request r JOIN r.photo p'
            .' WHERE r.photo = :photo ORDER BY c.createdAt ASC'
        )->setParameter('photo', $photo)->getResult();
    }

    /** La richiesta ancora aperta su una foto, se esiste. */
    public function openForPhoto(Photo $photo): ?CritiqueRequest
    {
        return $this->em->getRepository(CritiqueRequest::class)->findOneBy(['photo' => $photo, 'status' => 'OPEN']);
    }

    public function findRequest(string $id): ?CritiqueRequest
    {
        return $this->findEntity(CritiqueRequest::class, $id);
    }

    public function find(string $id): ?Critique
    {
        return $this->findEntity(Critique::class, $id);
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T|null
     */
    private function findEntity(string $class, string $id): ?object
    {
        try {
            return $this->em->find($class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}

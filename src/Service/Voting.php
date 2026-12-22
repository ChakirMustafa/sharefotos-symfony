<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Candidate;
use App\Entity\Photo;
use App\Entity\User;
use App\Entity\Vote;
use App\Twig\AppExtension;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * Concorso fotografico: candidature, voto, modalita' di voto e classifica.
 * Rispecchia src/services/voting.ts: un voto per foto (vincolo unico), la
 * classifica a pari merito e la coda "meno votate prima".
 */
final class Voting
{
    /** Candidati per pagina nell'elenco pubblico. */
    public const PAGE = 24;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Connection $connection,
    ) {
    }

    /** Solo i piani che includono il voto possono votare. */
    public function canVote(?User $user): bool
    {
        return null !== $user && (bool) (AppExtension::FEATURES[AppExtension::planOf($user)]['vote'] ?? false);
    }

    /**
     * Candidati visibili, dal piu' recente; una pagina piu' uno, per sapere se
     * esiste la pagina successiva.
     *
     * @return list<Candidate>
     */
    public function recent(int $page, ?string $genre, int $perPage = self::PAGE): array
    {
        $qb = $this->visible()->orderBy('c.createdAt', 'DESC')
            ->setFirstResult(max(0, ($page - 1) * $perPage))
            ->setMaxResults($perPage + 1);
        if (null !== $genre) {
            $qb->andWhere('p.genre = :genre')->setParameter('genre', $genre);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Classifica con pari merito: 1, 2, 2, 4...
     *
     * @return list<array{rank: int, candidate: Candidate}>
     */
    public function top(int $limit = 50): array
    {
        $list = $this->visible()->andWhere('c.votes > 0')
            ->orderBy('c.votes', 'DESC')->addOrderBy('c.createdAt', 'ASC')
            ->setMaxResults($limit)->getQuery()->getResult();

        $out = [];
        foreach ($list as $i => $candidate) {
            $tie = $i > 0 && $list[$i - 1]->getVotes() === $candidate->getVotes();
            $out[] = ['rank' => $tie ? $out[$i - 1]['rank'] : $i + 1, 'candidate' => $candidate];
        }

        return $out;
    }

    /**
     * Insieme degli id dei candidati gia' votati dall'utente.
     *
     * @param list<string> $ids
     *
     * @return array<string, true>
     */
    public function votedBy(?User $user, array $ids): array
    {
        if (null === $user || !$ids) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT "candidateId" FROM "Vote" WHERE "userId" = :user AND "candidateId" IN (:ids)',
            ['user' => $user->getId()->toRfc4122(), 'ids' => $ids],
            ['ids' => ArrayParameterType::STRING],
        );
        $set = [];
        foreach ($rows as $row) {
            $set[$row['candidateId']] = true;
        }

        return $set;
    }

    /**
     * Esprime o ritira un voto. Un doppio voto non cambia nulla e restituisce
     * l'errore "duplicate".
     *
     * @return array{error?: string, votes?: int}
     */
    public function vote(User $user, string $candidateId): array
    {
        $candidate = $this->find($candidateId);
        if (null === $candidate) {
            return ['error' => 'vote.error.closed'];
        }
        if (!$this->canVote($user)) {
            return ['error' => 'vote.error.pro_only', 'votes' => $candidate->getVotes()];
        }

        $photo = $candidate->getPhoto();
        if ($photo->getUser()->getId()->equals($user->getId())) {
            return ['error' => 'vote.error.own', 'votes' => $candidate->getVotes()];
        }
        if ('PUBLIC' !== $photo->getVisibility() || $photo->isHidden()) {
            return ['error' => 'vote.error.closed', 'votes' => $candidate->getVotes()];
        }

        $votes = $candidate->getVotes();
        try {
            $this->em->persist((new Vote())->setCandidate($candidate)->setUser($user));
            $candidate->setVotes($votes + 1);
            $this->em->flush();

            return ['votes' => $candidate->getVotes()];
        } catch (UniqueConstraintViolationException) {
            return ['error' => 'vote.error.duplicate', 'votes' => $votes];
        }
    }

    /**
     * @return array{error?: string, votes?: int}
     */
    public function unvote(User $user, string $candidateId): array
    {
        try {
            $id = $this->uuid($candidateId)->toRfc4122();
        } catch (\InvalidArgumentException) {
            return ['error' => 'vote.error.not_voted'];
        }
        $args = ['candidate' => $id, 'user' => $user->getId()->toRfc4122()];
        $removed = $this->connection->executeStatement(
            'DELETE FROM "Vote" WHERE "candidateId" = :candidate AND "userId" = :user',
            $args,
        );
        if (0 === $removed) {
            return ['error' => 'vote.error.not_voted'];
        }
        $this->connection->executeStatement(
            'UPDATE "Candidate" SET votes = votes - 1 WHERE id = :candidate AND votes > 0',
            ['candidate' => $candidateId],
        );

        return ['votes' => (int) $this->connection->fetchOne('SELECT votes FROM "Candidate" WHERE id = :candidate', ['candidate' => $candidateId])];
    }

    /**
     * Coda della modalita' di voto: prima le foto con meno voti, la foto
     * indicata in testa quando presente.
     *
     * @param list<string> $exclude
     *
     * @return list<Candidate>
     */
    public function queue(User $user, array $exclude, int $limit, ?string $first = null): array
    {
        $qb = $this->unvotedBy($user)
            ->orderBy('c.votes', 'ASC')->addOrderBy('c.createdAt', 'DESC')
            ->setMaxResults($limit);
        if ($exclude) {
            $qb->andWhere('c.id NOT IN (:exclude)')
                ->setParameter('exclude', array_map(static fn (string $id): Uuid => Uuid::fromString($id), $exclude));
        }
        /** @var list<Candidate> $list */
        $list = $qb->getQuery()->getResult();

        if (null === $first || \in_array($first, $exclude, true)) {
            return $list;
        }
        $head = $this->unvotedBy($user)->andWhere('c.id = :first')
            ->setParameter('first', $this->uuid($first))->getQuery()->getOneOrNullResult();
        if (!$head instanceof Candidate) {
            return $list;
        }

        $rest = array_values(array_filter($list, static fn (Candidate $c): bool => !$c->getId()->equals($head->getId())));

        return array_slice([$head, ...$rest], 0, $limit);
    }

    /** Quante candidate l'utente non ha ancora votato. */
    public function remainingFor(User $user): int
    {
        return (int) $this->unvotedBy($user)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();
    }

    /**
     * Foto proponibili al concorso: proprie, fuori da una serie, non nascoste
     * e non ancora candidate.
     *
     * @return list<Photo>
     */
    public function eligiblePhotos(User $user): array
    {
        /** @var list<Photo> $list */
        $list = $this->em->createQueryBuilder()->select('p')->from(Photo::class, 'p')
            ->andWhere('p.user = :me')->setParameter('me', $user)
            ->andWhere('p.series IS NULL')
            ->andWhere('p.hidden = false')
            ->andWhere('NOT EXISTS (SELECT 1 FROM App\Entity\Candidate c WHERE c.photo = p)')
            ->orderBy('p.createdAt', 'DESC')
            ->getQuery()->getResult();

        return $list;
    }

    /**
     * Candidature proposte dall'utente, dalla piu' votata.
     *
     * @return list<Candidate>
     */
    public function proposedBy(User $user): array
    {
        /** @var list<Candidate> $list */
        $list = $this->em->createQueryBuilder()->select('c')->addSelect('p')->addSelect('u')
            ->from(Candidate::class, 'c')
            ->join('c.photo', 'p')->join('p.user', 'u')
            ->andWhere('c.proposer = :me')->setParameter('me', $user)
            ->orderBy('c.votes', 'DESC')
            ->getQuery()->getResult();

        return $list;
    }

    /** Propone una foto al concorso. Restituisce la chiave d'errore o null. */
    public function propose(User $user, Photo $photo): ?string
    {
        if (!(bool) (AppExtension::FEATURES[AppExtension::planOf($user)]['propose'] ?? false)) {
            return 'vote.error.plan_propose';
        }
        if (!$photo->getUser()->getId()->equals($user->getId())) {
            return 'vote.error.not_yours';
        }
        if (null !== $photo->getSeries()) {
            return 'vote.error.series';
        }
        if ($photo->isHidden()) {
            return 'vote.error.hidden';
        }
        if (null !== $this->em->getRepository(Candidate::class)->findOneBy(['photo' => $photo])) {
            return 'vote.error.already';
        }

        // Le candidature sono pubbliche: l'utente lo conferma nel modulo.
        $photo->setVisibility('PUBLIC');
        $this->em->persist((new Candidate())->setPhoto($photo)->setProposer($user));
        $this->em->flush();

        return null;
    }

    /** Ritira una candidatura: solo il proponente o un amministratore. */
    public function withdraw(User $user, string $candidateId): bool
    {
        $candidate = $this->find($candidateId);
        if (null === $candidate) {
            return false;
        }
        if (!$candidate->getProposer()->getId()->equals($user->getId()) && 'ADMIN' !== $user->getRole()) {
            return false;
        }
        $this->em->remove($candidate);
        $this->em->flush();

        return true;
    }

    /** Una foto privata o eliminata non puo' restare in concorso. */
    public function withdrawPhoto(Photo $photo): void
    {
        $this->em->createQuery('DELETE FROM App\Entity\Candidate c WHERE c.photo = :photo')
            ->setParameter('photo', $photo)
            ->execute();
    }

    /** Ricalcola il totale dei voti di ogni candidatura. */
    public function recount(): void
    {
        $this->connection->executeStatement(
            'UPDATE "Candidate" c SET votes = (SELECT COUNT(*) FROM "Vote" v WHERE v."candidateId" = c.id)',
        );
    }

    /** Candidati senza il voto dell'utente e senza le sue stesse foto. */
    private function unvotedBy(User $user): QueryBuilder
    {
        return $this->visible()
            ->andWhere('p.user <> :me')->setParameter('me', $user)
            ->andWhere('NOT EXISTS (SELECT 1 FROM App\Entity\Vote v WHERE v.candidate = c AND v.user = :me)');
    }

    private function visible(): QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('c')->addSelect('p')->addSelect('u')
            ->from(Candidate::class, 'c')
            ->join('c.photo', 'p')->join('p.user', 'u')
            ->andWhere('p.visibility = :visibility')->setParameter('visibility', 'PUBLIC')
            ->andWhere('p.hidden = false');
    }

    private function find(string $id): ?Candidate
    {
        try {
            $candidate = $this->em->find(Candidate::class, $this->uuid($id));
        } catch (\InvalidArgumentException) {
            return null;
        }

        return $candidate instanceof Candidate ? $candidate : null;
    }

    private function uuid(string $id): Uuid
    {
        return Uuid::fromString($id);
    }
}

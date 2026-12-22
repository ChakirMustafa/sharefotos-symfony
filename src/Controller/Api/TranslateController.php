<?php

declare(strict_types=1);

namespace App\Controller\Api;

use App\Entity\Comment;
use App\Entity\Critique;
use App\Entity\Photo;
use App\Entity\TranslationCache;
use App\Service\Translation\NullTranslationProvider;
use App\Service\Translation\TranslationProviderInterface;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Traduzione su richiesta del contenuto degli utenti (descrizione di una foto o
 * testo di un commento). Il risultato viene memorizzato in `TranslationCache`.
 */
final class TranslateController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        #[Autowire(service: NullTranslationProvider::class)]
        private readonly TranslationProviderInterface $provider,
    ) {
    }

    #[Route('/api/translate/{type}/{id}', name: 'api_translate', methods: ['GET'])]
    public function translate(string $type, string $id, Request $request): JsonResponse
    {
        if (!\in_array($type, ['photo', 'comment', 'critique'], true)) {
            return $this->json(['error' => 'invalid type'], 400);
        }

        $target = $request->query->get('lang');
        if (!\is_string($target) || !\array_key_exists($target, AppExtension::LOCALES)) {
            $target = $request->getLocale();
        }

        [$text, $from] = $this->source($type, $id);
        if (null === $text || '' === trim($text)) {
            return $this->json(['text' => '']);
        }

        $hash = sha1(trim($text));
        $cached = $this->em->find(TranslationCache::class, ['hash' => $hash, 'target' => $target]);
        if ($cached instanceof TranslationCache) {
            return $this->json(['text' => $cached->getText()]);
        }

        $out = $this->provider->translate($text, $from, $target);
        if (null === $out) {
            // Nessuna traduzione disponibile: si restituisce l'originale senza
            // scrivere nulla in cache.
            return $this->json(['text' => $text]);
        }

        $this->em->persist((new TranslationCache())->setHash($hash)->setTarget($target)->setText($out));
        $this->em->flush();

        return $this->json(['text' => $out]);
    }

    /**
     * Testo sorgente e lingua di partenza per il contenuto richiesto.
     *
     * @return array{0: ?string, 1: string}
     */
    private function source(string $type, string $id): array
    {
        try {
            $uuid = Uuid::fromString($id);
        } catch (\InvalidArgumentException) {
            return [null, ''];
        }

        if ('photo' === $type) {
            $photo = $this->em->find(Photo::class, $uuid);

            return $photo instanceof Photo ? [$photo->getDescription(), $photo->getLang()] : [null, ''];
        }

        if ('critique' === $type) {
            $critique = $this->em->find(Critique::class, $uuid);

            return $critique instanceof Critique
                ? [$critique->getWorks()."\n\n".$critique->getTryNext(), $critique->getLang()]
                : [null, ''];
        }

        $comment = $this->em->find(Comment::class, $uuid);

        return $comment instanceof Comment ? [$comment->getBody(), $comment->getLang()] : [null, ''];
    }
}

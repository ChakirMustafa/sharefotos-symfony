<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\SavedPhoto;
use App\Repository\PhotoRepository;
use App\Service\Feed\FeedBuilder;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Le foto salvate dall'utente, nell'ordine in cui le ha raccolte.
 * Rispecchia `GET /saved` di src/routes/app.ts e saved() di src/views/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class SavedController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
        private readonly FeedBuilder $feed,
    ) {
    }

    #[Route(
        '/{_locale}/app/saved',
        name: 'app_saved',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        /** @var list<SavedPhoto> $saved */
        $saved = $this->em->getRepository(SavedPhoto::class)
            ->findBy(['user' => $me], ['createdAt' => 'DESC']);
        $ids = array_map(static fn (SavedPhoto $s): string => $s->getPhoto()->getId()->toRfc4122(), $saved);

        $items = $this->feed->build($this->photos->byIds($ids, 200), $me);
        // I salvataggi piu' recenti restano in testa
        usort($items, static function ($a, $b) use ($ids): int {
            return array_search($a->photo->getId()->toRfc4122(), $ids, true)
                <=> array_search($b->photo->getId()->toRfc4122(), $ids, true);
        });

        return $this->render('page/app/saved.html.twig', ['grid' => 'two', 'items' => $items]);
    }
}

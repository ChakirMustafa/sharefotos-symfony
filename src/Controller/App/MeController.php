<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Comment;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Repository\UserRepository;
use App\Service\Feed\FeedBuilder;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * La pagina personale "Io": attivita' recente, statistiche, foto pubbliche e
 * private e le reazioni date. Rispecchia `GET /me` di src/routes/app.ts e
 * me() di src/views/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class MeController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
        private readonly UserRepository $users,
        private readonly FeedBuilder $feed,
    ) {
    }

    #[Route(
        '/{_locale}/app/me',
        name: 'app_me',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function index(ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        $mine = $this->photos->own($me, 200);
        $activity = $this->feed->build(array_slice($mine, 0, 60), $me);
        $comments = $this->ownComments($me);
        $reactions = $this->reactions($me);
        $counts = $this->users->followCounts($me);
        $credits = (int) $me->getCritiqueCredits();

        $statistics = [
            'uploads' => $this->scalar('SELECT COUNT(*) FROM "Photo" WHERE "userId" = :me', $me),
            'likesReceived' => $this->scalar('SELECT COUNT(*) FROM "Reaction" r JOIN "Photo" p ON p.id = r."photoId" WHERE p."userId" = :me AND p.visibility = \'PUBLIC\' AND p.hidden = false', $me),
            'likesGiven' => $this->scalar('SELECT COUNT(*) FROM "Reaction" WHERE "userId" = :me', $me),
            'commentsReceived' => $this->scalar('SELECT COUNT(*) FROM "Comment" c JOIN "Photo" p ON p.id = c."photoId" WHERE p."userId" = :me AND c.hidden = false AND p.visibility = \'PUBLIC\' AND p.hidden = false', $me),
            'commentsGiven' => $this->scalar('SELECT COUNT(*) FROM "Comment" WHERE "userId" = :me AND hidden = false', $me),
            'followers' => $counts['followers'],
            'following' => $counts['following'],
            // Coach e critiche arrivano con l'area social
            'analyses' => 0,
            'exercisesDone' => 0,
            'credits' => $credits,
        ];

        // Attivita': foto pubblicate e commenti su foto pubbliche in un'unica linea temporale
        $entries = [];
        foreach ($activity as $item) {
            $entries[] = ['at' => $item->photo->getCreatedAt(), 'kind' => 'photo', 'id' => $item->photo->getId()->toRfc4122(), 'item' => $item];
        }
        foreach ($comments as $comment) {
            $entries[] = ['at' => $comment->getCreatedAt(), 'kind' => 'comment', 'id' => $comment->getId()->toRfc4122(), 'item' => $comment];
        }
        usort($entries, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return $this->render('page/app/me.html.twig', [
            'grid' => 'two',
            'photos' => $mine,
            'entries' => $entries,
            'reactions' => $reactions,
            'statistics' => $statistics,
        ]);
    }

    /** @return list<Comment> commenti scritti dall'utente su foto pubbliche */
    private function ownComments(User $me): array
    {
        return $this->em->createQueryBuilder()
            ->select('c', 'u', 'p')->from(Comment::class, 'c')
            ->join('c.user', 'u')->join('c.photo', 'p')->join('p.user', 'pu')
            ->andWhere('c.user = :me')->andWhere('c.hidden = false')
            ->andWhere('p.visibility = :vis')->andWhere('p.hidden = false')->andWhere('pu.blockedAt IS NULL')
            ->setParameter('me', $me)->setParameter('vis', 'PUBLIC')
            ->orderBy('c.createdAt', 'DESC')->setMaxResults(60)
            ->getQuery()->getResult();
    }

    /** @return list<\App\Service\Feed\FeedItem> reazioni date, dalla piu' recente */
    private function reactions(User $me): array
    {
        $ids = $this->em->getConnection()->fetchFirstColumn(
            'SELECT r."photoId" FROM "Reaction" r JOIN "Photo" p ON p.id = r."photoId" JOIN "User" u ON u.id = p."userId"'
            .' WHERE r."userId" = :me AND p.visibility = \'PUBLIC\' AND p.hidden = false AND u."blockedAt" IS NULL'
            .' ORDER BY r."createdAt" DESC',
            ['me' => $me->getId()->toRfc4122()],
        );

        $items = $this->feed->build($this->photos->byIds($ids, 200), $me);
        usort($items, static function ($a, $b) use ($ids): int {
            return array_search($a->photo->getId()->toRfc4122(), $ids, true)
                <=> array_search($b->photo->getId()->toRfc4122(), $ids, true);
        });

        return $items;
    }

    private function scalar(string $sql, User $me): int
    {
        return (int) $this->em->getConnection()->fetchOne($sql, ['me' => $me->getId()->toRfc4122()]);
    }
}

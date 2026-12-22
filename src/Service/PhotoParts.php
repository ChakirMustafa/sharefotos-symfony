<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Comment;
use App\Entity\Critique;
use App\Entity\CritiqueRequest;
use App\Entity\Photo;
use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Service\Feed\FeedBuilder;
use App\Service\Feed\FeedItem;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Tutto quello che serve a disegnare una foto e i suoi dintorni: la foto
 * arricchita, le categorie, i commenti in conversazioni, chi ha reagito e le
 * altre foto dello stesso autore o genere. E' il porting di
 * src/routes/photo-parts.ts.
 */
final class PhotoParts
{
    public function __construct(
        private readonly PhotoRepository $photos,
        private readonly FeedBuilder $feed,
        private readonly Critiques $critiques,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @return array{
     *     item: FeedItem,
     *     isOwner: bool,
     *     categories: list<string>,
     *     more: list<FeedItem>,
     *     threads: list<array{comment: Comment, replies: list<Comment>}>,
     *     reactors: list<array{user: User, kind: string}>,
     *     byAuthor: list<FeedItem>,
     *     critiques: list<Critique>,
     *     critiqueOpen: ?CritiqueRequest,
     * }
     */
    public function build(Photo $photo, ?User $viewer): array
    {
        $item = $this->feed->build([$photo], $viewer)[0];

        return [
            'item' => $item,
            'isOwner' => null !== $viewer && $viewer->getId()->equals($photo->getUser()->getId()),
            'categories' => $this->photos->categoriesOf($photo),
            'more' => $this->feed->build($this->photos->moreOfGenre($photo, 6), $viewer),
            'threads' => $this->threads($photo),
            'reactors' => $this->reactors($photo),
            'byAuthor' => $this->feed->build($this->photos->moreOfAuthor($photo, 6), $viewer),
            'critiques' => $this->critiques->forPhoto($photo),
            'critiqueOpen' => $this->critiques->openForPhoto($photo),
        ];
    }

    /**
     * Commenti visibili raggruppati in conversazioni: le radici in ordine
     * cronologico, le risposte sotto la propria radice.
     *
     * @return list<array{comment: Comment, replies: list<Comment>}>
     */
    public function threads(Photo $photo): array
    {
        /** @var list<Comment> $comments */
        $comments = $this->em->createQuery(
            'SELECT c, u FROM App\Entity\Comment c JOIN c.user u'
            .' WHERE c.photo = :photo AND c.hidden = false AND u.blockedAt IS NULL ORDER BY c.createdAt ASC'
        )->setParameter('photo', $photo)->getResult();

        $threads = [];
        $index = [];
        foreach ($comments as $comment) {
            if (null === $comment->getParent()) {
                $index[$comment->getId()->toRfc4122()] = \count($threads);
                $threads[] = ['comment' => $comment, 'replies' => []];
            }
        }
        foreach ($comments as $comment) {
            $parent = $comment->getParent();
            if (null === $parent) {
                continue;
            }
            $key = $parent->getId()->toRfc4122();
            if (isset($index[$key])) {
                $threads[$index[$key]]['replies'][] = $comment;
            } else {
                $threads[] = ['comment' => $comment, 'replies' => []];
            }
        }

        return $threads;
    }

    /**
     * Chi ha reagito di recente, con il tipo di reazione.
     *
     * @return list<array{user: User, kind: string}>
     */
    public function reactors(Photo $photo, int $limit = 24): array
    {
        $rows = $this->em->createQuery(
            'SELECT r, u FROM App\Entity\Reaction r JOIN r.user u'
            .' WHERE r.photo = :photo AND u.blockedAt IS NULL ORDER BY r.createdAt DESC'
        )->setParameter('photo', $photo)->setMaxResults($limit)->getResult();

        $reactors = [];
        foreach ($rows as $row) {
            $reactors[] = ['user' => $row->getUser(), 'kind' => $row->getKind()];
        }

        return $reactors;
    }
}

<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Comment;
use App\Entity\User;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;

/**
 * Cancellazione di un commento: la puo' fare chi lo ha scritto o un
 * amministratore; le risposte al commento spariscono con esso. Rispecchia
 * `POST /comments/:id/delete` di src/routes/site.ts.
 */
final class CommentDeleteController extends AbstractController
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/comments/{id}/delete',
        name: 'app_comment_delete',
        methods: ['POST'],
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function delete(string $id, Request $request, ViewContext $ctx): RedirectResponse
    {
        $back = $this->back($request, $ctx->locale());

        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirect($back);
        }

        try {
            $comment = $this->em->find(Comment::class, Uuid::fromString($id));
        } catch (\InvalidArgumentException) {
            $comment = null;
        }
        if (!$comment instanceof Comment) {
            throw new NotFoundHttpException();
        }

        /** @var User $me */
        $me = $ctx->user();
        if ($comment->getUser()->getId()->equals($me->getId()) || 'ADMIN' === $me->getRole()) {
            $this->em->createQuery('DELETE FROM '.Comment::class.' c WHERE c.parent = :parent')
                ->setParameter('parent', $comment)
                ->execute();
            $this->em->remove($comment);
            $this->em->flush();
        }

        return $this->redirect($back);
    }

    /** Pagina da cui si e' arrivati, ma solo se appartiene a questo sito. */
    private function back(Request $request, string $locale): string
    {
        $referer = (string) $request->headers->get('referer', '');
        $path = '';
        if ('' !== $referer) {
            $parts = parse_url($referer);
            if (\is_array($parts) && ($parts['host'] ?? null) === $request->getHost()) {
                $path = (string) ($parts['path'] ?? '/');
                if (isset($parts['query']) && '' !== $parts['query']) {
                    $path .= '?'.$parts['query'];
                }
            }
        }

        return str_starts_with($path, '/') && !str_starts_with($path, '//') ? $path : '/'.$locale;
    }
}

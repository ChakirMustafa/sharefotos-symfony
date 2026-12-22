<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\Coach;
use App\Service\Tracker;
use App\Service\ViewContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Riepilogo mensile ("Wrapped"): attivita', competenza migliorata, abitudine
 * quasi risolta e migliore foto del mese. La pagina interna ha un collegamento
 * condivisibile firmato; quella pubblica verifica la firma e funziona senza
 * accesso. Rispecchia le rotte /wrapped di src/routes/coach.ts e la vista
 * wrapped() di src/views/coach.ts.
 */
final class WrappedController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Coach $coach,
        private readonly Tracker $tracker,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    /** Riepilogo del mese corrente (o di quello indicato) dell'utente. */
    #[IsGranted('ROLE_USER')]
    #[Route(
        '/{_locale}/app/wrapped/{month?}',
        name: 'app_wrapped',
        requirements: ['_locale' => '%app.locales_regex%', 'month' => '20\d\d-(0[1-9]|1[0-2])'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET'],
    )]
    public function internal(?string $month, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        $month ??= gmdate('Y-m');
        if (!$this->coach->validMonth($month)) {
            throw $this->createNotFoundException();
        }

        $prev = (new \DateTimeImmutable($month.'-01'))->modify('-1 month')->format('Y-m');
        $sig = $this->signature($me->getUsername(), $month);
        $share = $this->generateUrl('app_wrapped_public', [
            '_locale' => $ctx->locale(),
            'username' => $me->getUsername(),
            'month' => $month,
        ], UrlGeneratorInterface::ABSOLUTE_URL).'?sig='.$sig;

        return $this->render('page/wrapped.html.twig', [
            'w' => $this->coach->wrapped($me, $month),
            'user' => $me,
            'share' => $share,
            'prev' => $prev,
            'isPublic' => false,
        ]);
    }

    /** Riepilogo condiviso: accessibile solo con la firma corretta. */
    #[Route(
        '/{_locale}/wrapped/{username}/{month}',
        name: 'app_wrapped_public',
        requirements: [
            '_locale' => '%app.locales_regex%',
            'username' => '[A-Za-z0-9_.-]{2,30}',
            'month' => '20\d\d-(0[1-9]|1[0-2])',
        ],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET'],
    )]
    public function public(string $username, string $month, Request $request, ViewContext $ctx): Response
    {
        if (!$this->coach->validMonth($month)) {
            throw new NotFoundHttpException();
        }
        $sig = (string) $request->query->get('sig', '');
        if ('' === $sig || !hash_equals($this->signature($username, $month), $sig)) {
            throw new NotFoundHttpException();
        }

        $user = $this->em->getRepository(User::class)->findOneBy(['username' => $username]);
        if (!$user instanceof User) {
            throw new NotFoundHttpException();
        }

        $viewer = $ctx->user();
        $this->tracker->track('wrapped_view', $viewer, ['owner' => $viewer?->getId()->equals($user->getId()) ?? false]);

        return $this->render('page/wrapped.html.twig', [
            'w' => $this->coach->wrapped($user, $month),
            'user' => $user,
            'share' => '',
            'prev' => null,
            'isPublic' => true,
        ]);
    }

    /** Firma del collegamento condiviso: HMAC-SHA256 in base64url. */
    private function signature(string $username, string $month): string
    {
        return rtrim(strtr(base64_encode(hash_hmac('sha256', 'wrapped:'.$username.':'.$month, $this->secret, true)), '+/', '-_'), '=');
    }
}

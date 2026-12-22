<?php

declare(strict_types=1);

namespace App\Controller\App;

use App\Entity\Photo;
use App\Entity\User;
use App\Service\Flash;
use App\Service\Portfolio;
use App\Service\Tracker;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Portfolio dell'autore: scelta e ordine delle foto pubbliche mostrate ai
 * clienti, piu' i dati di contatto. Rispecchia GET|POST /portfolio di
 * src/routes/app.ts e portfolioEditor()/portfolioLocked() di src/views/app.ts.
 */
#[IsGranted('ROLE_USER')]
final class AppPortfolioController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Portfolio $portfolio,
        private readonly Tracker $tracker,
        private readonly Flash $flash,
    ) {
    }

    #[Route(
        '/{_locale}/app/portfolio',
        name: 'app_portfolio',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
        methods: ['GET', 'POST'],
    )]
    public function portfolio(Request $request, ViewContext $ctx): Response
    {
        $me = $ctx->user();
        \assert(null !== $me);

        return $request->isMethod('POST')
            ? $this->save($request, $me)
            : $this->editor($me);
    }

    /** Editor del portfolio, o invito all'upgrade per i piani senza la funzione. */
    private function editor(User $me): Response
    {
        if (!$this->allowed($me)) {
            return $this->render('page/app/portfolio.html.twig', [
                'grid' => 'two',
                'locked' => true,
                'photos' => [],
                'limit' => 0,
            ]);
        }

        return $this->render('page/app/portfolio.html.twig', [
            'grid' => 'two',
            'locked' => false,
            'photos' => $this->publicPhotos($me),
            'limit' => $this->portfolio->limit($me),
        ]);
    }

    /** Salva impostazioni, dati di contatto e selezione ordinata delle foto. */
    private function save(Request $request, User $me): RedirectResponse
    {
        if (!$this->allowed($me)) {
            return $this->redirectToRoute('app_portfolio');
        }
        if (!$this->isCsrfTokenValid('api', (string) $request->request->get('_token', ''))) {
            return $this->redirectToRoute('app_portfolio');
        }

        $email = strtolower(trim((string) $request->request->get('contactEmail', '')));
        if ('' !== $email && !filter_var($email, \FILTER_VALIDATE_EMAIL)) {
            $this->flash->add('error', 'flash.email_invalid');

            return $this->redirectToRoute('app_portfolio');
        }

        $layout = (string) $request->request->get('layout', 'grid');
        if (!\in_array($layout, AppExtension::LAYOUTS, true)) {
            $layout = 'grid';
        }

        $me->setPortfolioOn(null !== $request->request->get('on'))
            ->setPortfolioLayout($layout)
            ->setHeadline($this->text($request->request->get('headline'), 100))
            ->setCity($this->text($request->request->get('city'), 60))
            ->setWebsite($this->webUrl((string) $request->request->get('website', '')))
            ->setContactEmail('' !== $email ? $email : null);
        $this->em->flush();

        $n = $this->portfolio->select($me, $request->request->all('photos'));
        $this->tracker->track('portfolio_saved', $me, ['photos' => $n, 'on' => $me->isPortfolioOn()]);
        $this->flash->add('success', 'portfolio.saved');

        return $this->redirectToRoute('app_portfolio');
    }

    /** Foto pubbliche dell'autore, quelle scelte per prime nell'ordine deciso. */
    private function publicPhotos(User $me): array
    {
        return $this->em->createQueryBuilder()
            ->select('p')->from(Photo::class, 'p')
            ->andWhere('p.user = :me')->setParameter('me', $me)
            ->andWhere('p.visibility = :vis')->setParameter('vis', 'PUBLIC')
            ->andWhere('p.hidden = false')
            ->orderBy('p.portfolioPos', 'ASC')->addOrderBy('p.createdAt', 'DESC')
            ->getQuery()->getResult();
    }

    /** Testo ripulito e troncato, oppure null se vuoto. */
    private function text(mixed $value, int $max): ?string
    {
        $out = mb_substr(trim((string) $value), 0, $max);

        return '' !== $out ? $out : null;
    }

    /** Sito web accettato solo se http(s) valido, troncato a 200 caratteri. */
    private function webUrl(string $value): ?string
    {
        $value = trim($value);

        return 1 === preg_match('~^https?://[^\s/$.?#].[^\s]*$~i', $value) ? mb_substr($value, 0, 200) : null;
    }

    private function allowed(User $me): bool
    {
        return (bool) (AppExtension::FEATURES[AppExtension::planOf($me)]['portfolio'] ?? false);
    }
}

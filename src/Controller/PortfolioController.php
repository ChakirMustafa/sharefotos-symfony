<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\PhotoRepository;
use App\Service\ViewContext;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Il portfolio pubblico di un autore: una pagina per i clienti, senza la
 * cornice della community. Rispecchia `GET /portfolio/:username` di
 * src/routes/site.ts e portfolio() di src/views/site.ts.
 */
final class PortfolioController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly PhotoRepository $photos,
    ) {
    }

    #[Route(
        '/{_locale}/portfolio/{username}',
        name: 'app_portfolio_public',
        requirements: ['_locale' => '%app.locales_regex%'],
        defaults: ['_locale' => '%app.default_locale%'],
    )]
    public function show(string $username, ViewContext $ctx): Response
    {
        $author = $this->em->getRepository(User::class)->findOneBy([
            'username' => mb_strtolower($username),
            'blockedAt' => null,
        ]);
        if (!$author instanceof User) {
            throw new NotFoundHttpException();
        }

        // Il portfolio e' pubblico solo finche' il piano lo comprende
        $included = (bool) (AppExtension::FEATURES[$author->getPlan()]['portfolio'] ?? false);
        $me = $ctx->user();
        $own = null !== $me && $me->getId()->equals($author->getId());
        $live = $author->isPortfolioOn() && $included;

        if (!$live && !$own) {
            throw new NotFoundHttpException();
        }
        if (!$included) {
            return new RedirectResponse('/'.$ctx->locale().'/app/portfolio');
        }

        $website = (string) $author->getWebsite();
        $host = '' === $website ? '' : rtrim((string) preg_replace('#^https?://(www\.)?#', '', $website), '/');

        return $this->render('page/portfolio.html.twig', [
            'author' => $author,
            'photos' => $this->photos->portfolioPhotos($author),
            'own' => $own,
            'host' => $host,
        ]);
    }
}

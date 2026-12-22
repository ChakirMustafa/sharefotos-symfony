<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\Flash;
use App\Twig\AppExtension;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

/**
 * Iscrizione: crea l'account, lo autentica e apre il feed. Rispecchia
 * src/routes/auth.ts (validazione, unicita' di email e username, lingua).
 */
final class RegistrationController extends AbstractController
{
    private const USERNAME_RE = '/^[a-z0-9_.]{3,24}$/';

    #[Route(
        '/{_locale}/register',
        name: 'app_register',
        requirements: ['_locale' => '%app.locales_regex%'],
        methods: ['GET', 'POST'],
    )]
    public function register(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        TokenStorageInterface $tokenStorage,
        Flash $flash,
    ): Response {
        if ($request->getMethod() === 'POST') {
            return $this->create($request, $users, $em, $hasher, $tokenStorage, $flash);
        }

        return $this->form($request, ['name' => '', 'username' => '', 'email' => '', 'level' => 'amatoriale', 'genres' => []]);
    }

    private function create(
        Request $request,
        UserRepository $users,
        EntityManagerInterface $em,
        UserPasswordHasherInterface $hasher,
        TokenStorageInterface $tokenStorage,
        Flash $flash,
    ): Response {
        $name = trim((string) $request->request->get('name', ''));
        $username = mb_strtolower(trim((string) $request->request->get('username', '')));
        $email = mb_strtolower(trim((string) $request->request->get('email', '')));
        $password = (string) $request->request->get('password', '');
        $level = (string) $request->request->get('level', 'amatoriale');
        $genres = (array) $request->request->all('genres');
        $terms = $request->request->get('terms');

        $form = ['name' => $name, 'username' => $username, 'email' => $email, 'level' => $level, 'genres' => $genres];

        $error = match (true) {
            \strlen($name) < 2 || \strlen($name) > 60 => 'register.error.name',
            !preg_match(self::USERNAME_RE, $username) => 'register.error.username',
            !filter_var($email, \FILTER_VALIDATE_EMAIL) => 'flash.email_invalid',
            \strlen($password) < 8 => 'register.error.password',
            'on' !== $terms => 'register.error.terms',
            [] !== $users->findByUsername($username) => 'register.error.username_taken',
            null !== $users->findOneBy(['email' => $email]) => 'register.error.email_taken',
            default => null,
        };

        if (null !== $error) {
            return $this->form($request, $form, $error, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        if (!\in_array($level, AppExtension::LEVELS, true)) {
            $level = 'amatoriale';
        }

        $user = new User();
        $user->setName($name);
        $user->setUsername($username);
        $user->setEmail($email);
        $user->setLevel($level);
        $user->setGenres(implode(',', array_values(array_filter($genres, static fn ($g): bool => \in_array($g, AppExtension::GENRES, true)))));
        $user->setLocale($request->getLocale());
        $user->setPassword($hasher->hashPassword($user, $password));

        $em->persist($user);
        $em->flush();

        $token = new UsernamePasswordToken($user, 'main', $user->getRoles());
        $tokenStorage->setToken($token);
        $request->getSession()->set('_security_main', serialize($token));

        $flash->add('success', 'register.welcome');

        return $this->redirectToRoute('app_feed', ['_locale' => $user->getLocale(), 'welcome' => '1']);
    }

    /** @param array{name: string, username: string, email: string, level: string, genres: array<int, string>} $form */
    private function form(Request $request, array $form, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->render('page/register.html.twig', [
            'form' => $form,
            'error' => $error,
        ], new Response(status: $status));
    }
}

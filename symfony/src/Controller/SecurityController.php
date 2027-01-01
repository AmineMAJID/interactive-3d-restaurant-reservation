<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/** Connexion et déconnexion de l'employé d'accueil. */
final class SecurityController extends AbstractController
{
    /** Formulaire traité par le firewall « main » (config/packages/security.yaml). */
    #[Route('/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, ?CsrfTokenManagerInterface $csrf = null): Response
    {
        // Déjà connecté : inutile de re-présenter le formulaire.
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('admin_home');
        }

        // Une seule lecture : ce getter retire l'erreur de la session.
        $error = $authenticationUtils->getLastAuthenticationError();

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $error,
            'errorMessage' => $this->errorMessage($error),
            'csrfToken' => $csrf?->getToken('authenticate')->getValue(),
        ]);
    }

    /** Interceptée par le firewall de déconnexion : cette méthode ne s'exécute jamais. */
    #[Route('/logout', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('Cette route est interceptée par le firewall de déconnexion.');
    }

    /** Messages d'erreur en français sans dépendre du composant translation. */
    private function errorMessage(?AuthenticationException $error): ?string
    {
        return match ($error?->getMessageKey()) {
            null => null,
            'Invalid credentials.' => 'Identifiant ou mot de passe incorrect.',
            default => 'Connexion impossible. Réessayez.',
        };
    }
}

<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Security\{EntraDiagnostic, EntraOidc};
use Symfony\Component\HttpFoundation\Request;

/**
 * Affiche la page de connexion et démarre le parcours Microsoft sur demande.
 * Le retour OIDC est intercepté par EntraAuthenticator avant l’exécution de callback().
 */
final class SecurityController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET'])]
    public function login(): Response
    {
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('home');
        }

        return $this->render('security/login.html.twig');
    }

    #[Route('/login/microsoft', name: 'app_entra_login', methods: ['GET'])]
    public function microsoft(Request $request, EntraOidc $oidc, EntraDiagnostic $diagnostic): Response
    {
        try {
            // La session OIDC doit être créée sur le même hôte que le retour Microsoft.
            $origin = $oidc->redirectOrigin();
            if ($request->getSchemeAndHttpHost() !== $origin) {
                return $this->redirect($origin.$this->generateUrl('app_entra_login'));
            }

            $url = $oidc->authenticate($request);
            if (!\is_string($url)) {
                throw new \RuntimeException('Missing authorization URL.');
            }

            return $this->redirect($url);
        } catch (\Throwable $exception) {
            // Message neutre à l’écran ; la cause précise va dans le journal pour l’administrateur.
            $diagnostic->technicalFailure('préparation de la redirection vers Microsoft', $exception);
            return $this->render('security/login.html.twig', ['configuration_error' => true], new Response(status: 503));
        }
    }

    #[Route('/login/microsoft/callback', name: 'app_entra_callback', methods: ['GET'])]
    public function callback(): Response
    {
        throw new \LogicException('The security authenticator handles this route.');
    }
}

<?php

namespace Apie\ApieBundle\Security;

use Apie\Core\ContextBuilders\ContextBuilderFactory;
use Apie\Core\ContextConstants;
use Apie\OauthServer\ContextBuilders\OauthBearerContextBuilder;
use Apie\OauthServer\Tokens\TokenService;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\PsrHttpMessage\HttpMessageFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Throwable;

/**
 * Makes Symfony security aware of requests authenticated with an access token of the apie oauth server
 * (for example after the authorization code flow with PKCE).
 *
 * Use it in a firewall with 'stateless: true' and 'request_matcher: apie.oauth_bearer_request_matcher', placed before
 * the firewall with the cookie/session authentication. In a stateful firewall the user would be stored in the session
 * and all later requests would be treated as a session login.
 */
class OauthBearerAuthenticator extends AbstractAuthenticator
{
    public const REQUEST_MATCHER_SERVICE = 'apie.oauth_bearer_request_matcher';

    public function __construct(
        private readonly TokenService $tokenService,
        private readonly HttpMessageFactoryInterface $httpMessageFactory,
        private readonly ContextBuilderFactory $contextBuilderFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    public function supports(Request $request): ?bool
    {
        return str_starts_with($request->headers->get('Authorization', ''), 'Bearer ');
    }

    public function authenticate(Request $request): Passport
    {
        $token = trim(substr($request->headers->get('Authorization', ''), 7));
        try {
            $psrRequest = $this->httpMessageFactory->createRequest($request)->withCookieParams([]);
            $context = $this->contextBuilderFactory->createFromRequest($psrRequest, $psrRequest->getAttributes());
        } catch (Throwable $error) {
            $this->logger->error('Could not authenticate oauth token: ' . $error->getMessage(), ['error' => $error]);
            throw new CustomUserMessageAuthenticationException('Could not authenticate user!', [], 0, $error);
        }
        $grant = $this->tokenService->readAccessToken($token, $context);
        // OauthBearerContextBuilder also checks the scope for the bounded context and if the user still exists.
        if ($grant === null
            || !$context->hasContext(ContextConstants::AUTHENTICATED_USER)
            || !is_array($context->getContext(OauthBearerContextBuilder::SCOPES_CONTEXT_KEY, false))) {
            throw new CustomUserMessageAuthenticationException('The access token is invalid or expired');
        }

        return new SelfValidatingPassport(new UserBadge($grant->user->toNative()));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(
            ['error' => 'invalid_token', 'error_description' => 'The access token is invalid or expired'],
            Response::HTTP_UNAUTHORIZED,
            ['WWW-Authenticate' => 'Bearer error="invalid_token"']
        );
    }
}

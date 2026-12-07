<?php
namespace Apie\ApieBundle\ContextBuilders;

use Apie\Common\Session\FormStateStorage;
use Apie\Core\Context\ApieContext;
use Apie\Core\ContextBuilders\ContextBuilderInterface;
use Apie\Core\ContextConstants;
use Apie\Core\Enums\RequestMethod;
use Apie\Core\ValueObjects\Utils;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

class SessionContextBuilder implements ContextBuilderInterface
{
    public function __construct(private readonly RequestStack $requestStack, private readonly FormStateStorage $formStateStorage = new FormStateStorage())
    {
    }

    public function process(ApieContext $context): ApieContext
    {
        $request = $this->requestStack->getMainRequest();
        if ($request && $request->hasSession()) {
            $session = $request->getSession();
            $context = $context->withContext(SessionInterface::class, $session);
            // TODO: move to its own context builder
            if ($context->getContext(RequestMethod::class, false) === RequestMethod::GET) {
                $formState = $this->formStateStorage->load($session, FormStateStorage::createFormKey($request->getRequestUri()));
                if ($context->hasContext(ContextConstants::DISPLAY_FORM)) {
                    $context = $context->withContext(
                        ContextConstants::RAW_CONTENTS,
                        Utils::toArray($formState['filled_in'])
                    );
                }
                $context = $context->withContext(
                    ContextConstants::VALIDATION_ERRORS,
                    Utils::toArray($formState['validation_errors'])
                );
                // TODO: unset from session
            }
        }

        return $context;
    }
}

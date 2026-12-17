<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\EventSubscriber;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends logged-out visitors to the login form instead of "Access denied".
 *
 * Only for the front page and CRM/node paths, so the rest of the site
 * behaves normally.
 */
class LoginRedirectSubscriber implements EventSubscriberInterface {

  public function __construct(protected AccountInterface $currentUser) {}

  public static function getSubscribedEvents(): array {
    // Run before Drupal's own 403 page handling.
    return [KernelEvents::EXCEPTION => ['onException', 100]];
  }

  public function onException(ExceptionEvent $event): void {
    if (!$event->getThrowable() instanceof AccessDeniedHttpException || !$this->currentUser->isAnonymous()) {
      return;
    }
    $request = $event->getRequest();
    if ($request->getRequestFormat() !== 'html') {
      return;
    }
    $path = $request->getPathInfo();
    if ($path !== '/' && !str_starts_with($path, '/crm') && !str_starts_with($path, '/node')) {
      return;
    }
    $login = Url::fromRoute('user.login', [], ['query' => ['destination' => $request->getRequestUri()]])
      ->toString(TRUE)
      ->getGeneratedUrl();
    // A plain RedirectResponse is never stored by the page cache.
    $event->setResponse(new RedirectResponse($login));
  }

}

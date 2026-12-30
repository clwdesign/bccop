<?php

namespace Drupal\bccop_certifications\EventSubscriber;

use Drupal\bccop_certifications\Entity\BCCOPCertification;
use Drupal\bccop_certifications\Verification\VerificationSync;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\node\NodeInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Sends members to their existing submission instead of a blank form.
 *
 * On a certification form node, if the member's active-year certification
 * already has a submission for that webform, redirects to its edit page, so
 * each form has only one submission per certification.
 */
class WebformRedirectSubscriber implements EventSubscriberInterface {

  public function __construct(
    protected RouteMatchInterface $routeMatch,
    protected AccountProxyInterface $currentUser,
    protected VerificationSync $verificationSync,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    // After routing (32), before the dynamic page cache (27) can answer.
    return [KernelEvents::REQUEST => ['redirectToSubmission', 28]];
  }

  /**
   * Redirects to the member's existing submission for this form node.
   */
  public function redirectToSubmission(RequestEvent $event): void {
    if (!$event->isMainRequest()
      || $this->currentUser->isAnonymous()
      || $this->routeMatch->getRouteName() !== 'entity.node.canonical') {
      return;
    }
    $node = $this->routeMatch->getParameter('node');
    if (!$node instanceof NodeInterface
      || !$node->hasField('field_bccop_form_section')
      || $node->get('field_bccop_form_section')->isEmpty()) {
      return;
    }
    $certification = BCCOPCertification::loadForOwnerYear((int) $this->currentUser->id(), $this->verificationSync->activeYear());
    if ($url = $certification?->submissionUrl($node)) {
      $event->setResponse(new RedirectResponse($url->toString()));
    }
  }

}

<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Theme;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Theme\ThemeNegotiatorInterface;
use Drupal\node\NodeInterface;
use Drupal\node\NodeTypeInterface;

/**
 * Shows every CRM page in the admin theme (Claro): light, clear, built for work.
 */
class CrmThemeNegotiator implements ThemeNegotiatorInterface {

  public function __construct(
    protected ConfigFactoryInterface $configFactory,
    protected AccountInterface $currentUser,
  ) {}

  /**
   * Whether this is a CRM page. Also used to decide where the nav bar shows.
   */
  public function isCrmPage(RouteMatchInterface $route_match): bool {
    if (!$this->currentUser->hasPermission('access dixons crm')) {
      return FALSE;
    }
    $route = (string) $route_match->getRouteName();
    if (str_starts_with($route, 'dixons_crm.')) {
      return TRUE;
    }
    if (str_starts_with($route, 'entity.node.')) {
      $node = $route_match->getParameter('node');
      return $node instanceof NodeInterface && in_array($node->bundle(), dixons_crm_bundles(), TRUE);
    }
    if ($route === 'node.add') {
      $type = $route_match->getParameter('node_type');
      $id = $type instanceof NodeTypeInterface ? $type->id() : (string) $type;
      return in_array($id, dixons_crm_bundles(), TRUE);
    }
    return FALSE;
  }

  public function applies(RouteMatchInterface $route_match): bool {
    return $this->isCrmPage($route_match) && (bool) $this->adminTheme();
  }

  public function determineActiveTheme(RouteMatchInterface $route_match): ?string {
    return $this->adminTheme();
  }

  protected function adminTheme(): ?string {
    return $this->configFactory->get('system.theme')->get('admin') ?: NULL;
  }

}

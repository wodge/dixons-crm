<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\dixons_crm\CaseInfo;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * At-a-glance pages for staff.
 *
 * These are plain controllers so the CRM works as soon as the recipe is
 * applied. Any of them can be replaced with a View later.
 */
class DashboardController extends ControllerBase {

  public function __construct(protected CaseInfo $caseInfo) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('dixons_crm.case_info'));
  }

  /**
   * /crm – funerals in date order with what's still outstanding.
   */
  public function dashboard(Request $request): array {
    $past = $request->query->get('show') === 'past';
    $closed = ['completed', 'cancelled'];

    $query = $this->entityTypeManager()->getStorage('node')->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'funeral_case')
      ->condition('field_case_status', $closed, $past ? 'IN' : 'NOT IN')
      ->sort('field_funeral_date.value', $past ? 'DESC' : 'ASC')
      ->pager(50);
    $cases = $this->entityTypeManager()->getStorage('node')->loadMultiple($query->execute());

    $rows = [];
    $this_week = 0;
    $needs_attention = 0;
    foreach ($cases as $case) {
      /** @var \Drupal\node\NodeInterface $case */
      $outstanding = $this->caseInfo->outstanding($case);
      $days = $this->caseInfo->daysToGo($case);
      if ($days !== NULL && $days >= 0 && $days <= 7) {
        $this_week++;
      }
      if ($outstanding) {
        $needs_attention++;
      }
      $date = $case->get('field_funeral_date')->date?->getTimestamp();
      $rows[] = [
        'data' => [
          ['data' => dixons_crm_when_cell($this->caseInfo, $date, NULL)],
          ['data' => [
            '#type' => 'inline_template',
            '#template' => '<strong class="dixons-name">{{ name }}</strong><div class="dixons-muted">{{ disposal }}{% if arranger %} · {{ arranger }}{% endif %}</div>',
            '#context' => [
              'name' => $case->toLink(),
              'disposal' => $this->caseInfo->listLabel($case, 'field_disposal'),
              'arranger' => $case->get('field_arranger')->entity?->getDisplayName() ?? '',
            ],
          ]],
          ['data' => dixons_crm_days_badge($days, $this->caseInfo->daysToGoText($case))],
          ['data' => dixons_crm_pill($this->caseInfo->listLabel($case, 'field_case_status'), (string) $case->get('field_case_status')->value)],
          ['data' => $outstanding
            ? ['#theme' => 'item_list', '#items' => $outstanding, '#attributes' => ['class' => ['dixons-todo']]]
            : dixons_crm_pill((string) $this->t('All confirmed'), 'confirmed'),
          ],
          ['data' => [
            '#theme' => 'links',
            '#attributes' => ['class' => ['dixons-row-actions']],
            '#links' => [
              'book' => ['title' => $this->t('+ Booking'), 'url' => dixons_crm_add_booking_url($case), 'attributes' => ['class' => ['button', 'button--extrasmall']]],
              'pdf' => ['title' => $this->t('Itinerary'), 'url' => Url::fromRoute('dixons_crm.itinerary_pdf', ['node' => $case->id()]), 'attributes' => ['class' => ['button', 'button--extrasmall'], 'target' => '_blank']],
            ],
          ]],
        ],
        'class' => [$outstanding ? 'dixons-row--todo' : 'dixons-row--done'],
      ];
    }

    $build = [
      '#attached' => ['library' => ['dixons_crm/crm']],
      '#cache' => [
        'tags' => ['node_list'],
        'contexts' => ['url.query_args', 'user.permissions', 'timezone'],
        'max-age' => 3600,
      ],
    ];
    if (!$past) {
      $build['cards'] = [
        '#type' => 'container',
        '#attributes' => ['class' => ['dixons-cards']],
        'week' => $this->card((string) $this->t('Funerals in the next 7 days'), $this_week, 'soon', Url::fromRoute('dixons_crm.dashboard')),
        'attention' => $this->card((string) $this->t('Funerals with things to do'), $needs_attention, $needs_attention ? 'todo' : 'done', Url::fromRoute('dixons_crm.dashboard')),
        'chase' => $this->card((string) $this->t('Bookings to chase'), count($this->caseInfo->bookingsToChase()), 'todo', Url::fromRoute('dixons_crm.chase')),
      ];
    }
    $build['tabs'] = [
      '#theme' => 'links',
      '#attributes' => ['class' => ['dixons-tabs']],
      '#links' => [
        'current' => ['title' => $this->t('Being arranged'), 'url' => Url::fromRoute('dixons_crm.dashboard'), 'attributes' => ['class' => $past ? [] : ['is-current']]],
        'past' => ['title' => $this->t('Completed and cancelled'), 'url' => Url::fromRoute('dixons_crm.dashboard', [], ['query' => ['show' => 'past']]), 'attributes' => ['class' => $past ? ['is-current'] : []]],
      ],
    ];
    $build['table'] = [
      '#type' => 'table',
      '#header' => [$this->t('Funeral'), $this->t('Name'), $this->t('When'), $this->t('Status'), $this->t('Still to do'), ''],
      '#rows' => $rows,
      '#empty' => $past ? $this->t('No completed funerals yet.') : $this->t('No funerals being arranged. Use "+ New funeral" at the top to add one.'),
      '#attributes' => ['class' => ['dixons-table', 'dixons-dashboard']],
    ];
    $build['pager'] = ['#type' => 'pager'];
    return $build;
  }

  /**
   * One summary card.
   */
  protected function card(string $label, int $count, string $modifier, Url $url): array {
    return [
      '#type' => 'inline_template',
      '#template' => '<a class="dixons-card dixons-card--{{ modifier }}" href="{{ url }}"><span class="dixons-card__count">{{ count }}</span><span class="dixons-card__label">{{ label }}</span></a>',
      '#context' => [
        'modifier' => $count ? $modifier : 'done',
        'url' => $url->toString(),
        'count' => $count,
        'label' => $label,
      ],
    ];
  }

  /**
   * /crm/chase – requested and provisional bookings, soonest first.
   */
  public function chase(): array {
    $rows = [];
    foreach ($this->caseInfo->bookingsToChase() as $booking) {
      $time = $booking->get('field_booking_time')->first();
      $supplier = $booking->get('field_supplier')->entity;
      $phone = (string) ($supplier?->get('field_phone')->value ?? '');
      $rows[] = [
        'data' => [
          ['data' => dixons_crm_when_cell($this->caseInfo, $time?->start_date?->getTimestamp(), $time?->end_date?->getTimestamp())],
          ['data' => [
            '#type' => 'inline_template',
            '#template' => '<strong>{{ what }}</strong><div class="dixons-muted">{{ supplier }}</div>',
            '#context' => [
              'what' => $this->caseInfo->supplierTypeLabel($booking),
              'supplier' => $supplier instanceof NodeInterface ? $supplier->toLink() : '',
            ],
          ]],
          ['data' => $phone ? ['#type' => 'link', '#title' => $phone, '#url' => Url::fromUri('tel:' . preg_replace('/[^0-9+]/', '', $phone))] : ['#markup' => '']],
          $booking->get('field_funeral')->entity?->toLink() ?? '',
          ['data' => dixons_crm_pill($this->caseInfo->listLabel($booking, 'field_booking_status'), (string) $booking->get('field_booking_status')->value)],
          ['data' => [
            '#type' => 'link',
            '#title' => $this->t('Update'),
            '#url' => $booking->toUrl('edit-form', ['query' => ['destination' => Url::fromRoute('dixons_crm.chase')->toString()]]),
            '#attributes' => ['class' => ['button', 'button--small']],
          ]],
        ],
        'class' => ['dixons-row--' . $booking->get('field_booking_status')->value],
      ];
    }
    return [
      '#attached' => ['library' => ['dixons_crm/crm']],
      'intro' => [
        '#type' => 'html_tag',
        '#tag' => 'p',
        '#value' => $this->t('Bookings that are requested or provisional, soonest first. Ring them, then click Update and mark them Confirmed.'),
        '#attributes' => ['class' => ['dixons-intro']],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('When'), $this->t('What and who'), $this->t('Phone'), $this->t('Funeral'), $this->t('Status'), ''],
        '#rows' => $rows,
        '#empty' => $this->t('Nothing to chase: everything coming up is confirmed.'),
        '#attributes' => ['class' => ['dixons-table']],
      ],
      '#cache' => [
        'tags' => ['node_list'],
        'contexts' => ['user.permissions', 'timezone'],
        'max-age' => 3600,
      ],
    ];
  }

  /**
   * /crm/suppliers – everyone Dixons book, grouped by type.
   */
  public function suppliers(): array {
    $storage = $this->entityTypeManager()->getStorage('node');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'supplier')
      ->sort('field_supplier_type')
      ->sort('title')
      ->execute();
    $rows = [];
    foreach ($storage->loadMultiple($ids) as $supplier) {
      /** @var \Drupal\node\NodeInterface $supplier */
      $rows[] = [
        $supplier->toLink(),
        $this->caseInfo->listLabel($supplier, 'field_supplier_type'),
        $supplier->get('field_in_house')->value ? $this->t('Dixons') : '',
        $supplier->get('field_phone')->value,
        $supplier->get('field_email')->value,
      ];
    }
    return [
      '#attached' => ['library' => ['dixons_crm/crm']],
      'add' => [
        '#type' => 'link',
        '#title' => $this->t('+ Add a supplier'),
        '#url' => Url::fromRoute('node.add', ['node_type' => 'supplier']),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Name'), $this->t('Type'), $this->t('Own'), $this->t('Phone'), $this->t('Email')],
        '#rows' => $rows,
        '#empty' => $this->t('No suppliers yet.'),
        '#attributes' => ['class' => ['dixons-table']],
      ],
      '#cache' => ['tags' => ['node_list'], 'contexts' => ['user.permissions']],
    ];
  }

}

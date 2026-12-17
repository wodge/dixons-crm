<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Controller;

use Dompdf\Dompdf;
use Dompdf\Options;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\dixons_crm\CaseInfo;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Response;

/**
 * Itinerary and driver sheet PDFs, rendered with Dompdf.
 */
class PrintController extends ControllerBase {

  public function __construct(
    protected CaseInfo $caseInfo,
    protected RendererInterface $renderer,
    protected FileSystemInterface $fileSystem,
  ) {}

  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('dixons_crm.case_info'),
      $container->get('renderer'),
      $container->get('file_system'),
    );
  }

  /**
   * Only funerals, and only if the user can see this one.
   */
  public function access(NodeInterface $node, AccountInterface $account): AccessResultInterface {
    return AccessResult::allowedIf($node->bundle() === 'funeral_case')
      ->andIf($node->access('view', $account, TRUE))
      ->addCacheableDependency($node);
  }

  public function itinerary(NodeInterface $node): Response {
    return $this->pdf($node, FALSE);
  }

  public function driverSheet(NodeInterface $node): Response {
    return $this->pdf($node, TRUE);
  }

  /**
   * Build the HTML and turn it into a PDF.
   */
  protected function pdf(NodeInterface $case, bool $driver): Response {
    if (!class_exists(Dompdf::class)) {
      return new Response('Dompdf is not installed. Run: composer require dompdf/dompdf:^3', 500, ['Content-Type' => 'text/plain']);
    }

    $build = [
      '#theme' => 'dixons_crm_print',
      '#heading' => $driver ? $this->t('Driver sheet') : $this->t('Funeral itinerary'),
      '#driver' => $driver,
      '#case' => $this->caseSummary($case),
      '#contacts' => $this->contacts($case, $driver),
      '#rows' => array_map(fn(array $row) => $row + [
        'when' => $this->caseInfo->formatRange($row['start'], $row['end'], 'D j M'),
      ], $this->caseInfo->timeline($case, $driver)),
      '#bookings' => $driver ? [] : $this->bookingSummary($case),
      '#wishes' => $driver ? '' : (string) $case->get('field_family_wishes')->value,
      '#printed_at' => $this->caseInfo->format(\Drupal::time()->getRequestTime(), 'j M Y H:i'),
      '#logo' => $this->logoDataUri(),
    ];
    $html = (string) $this->renderer->renderInIsolation($build);
    if (trim(strip_tags($html)) === '') {
      return new Response('The itinerary template rendered nothing. Check the dixons_crm_print template and clear caches.', 500, ['Content-Type' => 'text/plain']);
    }
    // ?html=1 shows the page Dompdf is given: handy for checking the layout,
    // and a fallback for printing straight from the browser.
    if (\Drupal::request()->query->get('html')) {
      return new Response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    $options = new Options();
    $options->set('isRemoteEnabled', FALSE);
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('tempDir', $this->fileSystem->getTempDirectory());
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();

    $name = preg_replace('/[^A-Za-z0-9]+/', '-', $case->label() ?? 'funeral');
    $filename = trim($name, '-') . ($driver ? '-driver-sheet' : '-itinerary') . '.pdf';

    return new Response($dompdf->output(), 200, [
      'Content-Type' => 'application/pdf',
      'Content-Disposition' => 'inline; filename="' . $filename . '"',
      'Cache-Control' => 'private, no-store',
    ]);
  }

  /**
   * The Dixons logo, embedded so Dompdf needn't read files from disk.
   */
  protected function logoDataUri(): string {
    $file = \Drupal::service('extension.list.module')->getPath('dixons_crm') . '/images/dixons-logo.png';
    return is_readable($file) ? 'data:image/png;base64,' . base64_encode(file_get_contents($file)) : '';
  }

  /**
   * Label => value pairs for the header box.
   */
  protected function caseSummary(NodeInterface $case): array {
    $date = $case->get('field_funeral_date')->date?->getTimestamp();
    $born = $case->get('field_date_of_birth')->date?->getTimestamp();
    $died = $case->get('field_date_of_death')->date?->getTimestamp();
    return array_filter([
      (string) $this->t('Name') => $case->label(),
      (string) $this->t('Funeral') => $this->caseInfo->format($date, 'l j F Y, H:i'),
      (string) $this->t('Type') => $this->caseInfo->listLabel($case, 'field_disposal'),
      (string) $this->t('Born') => $this->caseInfo->format($born, 'j F Y'),
      (string) $this->t('Died') => $this->caseInfo->format($died, 'j F Y'),
      (string) $this->t('Reference') => (string) $case->get('field_case_ref')->value,
      (string) $this->t('Arranger') => $case->get('field_arranger')->entity?->getDisplayName() ?? '',
    ]);
  }

  /**
   * Family contacts; drivers just get the main one.
   */
  protected function contacts(NodeInterface $case, bool $driver): array {
    $contacts = $driver
      ? array_filter([$this->caseInfo->mainContact($case)])
      : $case->get('field_contacts')->referencedEntities();
    return array_map(fn(NodeInterface $c) => [
      'name' => $c->label(),
      'relationship' => (string) $c->get('field_relationship')->value,
      'phone' => (string) $c->get('field_phone')->value,
      'main' => (bool) $c->get('field_main_contact')->value,
    ], array_values($contacts));
  }

  /**
   * Who's booked, for the office copy. No costs: these get handed out.
   */
  protected function bookingSummary(NodeInterface $case): array {
    $rows = [];
    foreach ($this->caseInfo->bookingsForCase($case, FALSE) as $booking) {
      $supplier = $booking->get('field_supplier')->entity;
      $rows[] = [
        'what' => $this->caseInfo->supplierTypeLabel($booking),
        'who' => $supplier?->label() ?? '',
        'phone' => (string) ($supplier?->get('field_phone')->value ?? ''),
        'status' => $this->caseInfo->listLabel($booking, 'field_booking_status'),
        'ref' => (string) $booking->get('field_supplier_ref')->value,
      ];
    }
    return $rows;
  }

}

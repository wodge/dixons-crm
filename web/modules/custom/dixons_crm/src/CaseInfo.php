<?php

declare(strict_types=1);

namespace Drupal\dixons_crm;

use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;
use Drupal\node\NodeInterface;

/**
 * Everything the CRM works out from a funeral and its bookings.
 *
 * Kept in one service so the case page, dashboard, clash check and PDFs
 * all agree with each other.
 */
class CaseInfo {

  use StringTranslationTrait;

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected DateFormatterInterface $dateFormatter,
  ) {}

  /**
   * Bookings for a funeral, earliest first.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function bookingsForCase(NodeInterface $case, bool $include_cancelled = TRUE): array {
    if ($case->isNew()) {
      return [];
    }
    $query = $this->nodeStorage()->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'booking')
      ->condition('field_funeral', $case->id())
      ->sort('field_booking_time.value');
    if (!$include_cancelled) {
      $query->condition('field_booking_status', 'cancelled', '<>');
    }
    return $this->nodeStorage()->loadMultiple($query->execute());
  }

  /**
   * Bookings with a supplier that haven't finished yet, earliest first.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function upcomingBookingsForSupplier(NodeInterface $supplier): array {
    if ($supplier->isNew()) {
      return [];
    }
    $ids = $this->nodeStorage()->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'booking')
      ->condition('field_supplier', $supplier->id())
      ->condition('field_booking_time.end_value', $this->nowStorage(), '>=')
      ->sort('field_booking_time.value')
      ->execute();
    return $this->nodeStorage()->loadMultiple($ids);
  }

  /**
   * Requested or provisional bookings that haven't happened yet.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function bookingsToChase(): array {
    $ids = $this->nodeStorage()->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'booking')
      ->condition('field_booking_status', ['requested', 'provisional'], 'IN')
      ->condition('field_booking_time.end_value', $this->nowStorage(), '>=')
      ->sort('field_booking_time.value')
      ->execute();
    return $this->nodeStorage()->loadMultiple($ids);
  }

  /**
   * Funerals a contact is connected to, most recent first.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function funeralsForContact(NodeInterface $contact): array {
    if ($contact->isNew()) {
      return [];
    }
    $ids = $this->nodeStorage()->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'funeral_case')
      ->condition('field_contacts', $contact->id())
      ->sort('field_funeral_date.value', 'DESC')
      ->execute();
    return $this->nodeStorage()->loadMultiple($ids);
  }

  /**
   * Live bookings starting between two timestamps, earliest first.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function bookingsBetween(int $from, int $to): array {
    $fmt = fn(int $ts) => (new \DateTimeImmutable('@' . $ts))
      ->setTimezone(new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE))
      ->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
    $ids = $this->nodeStorage()->getQuery()
      ->accessCheck(TRUE)
      ->condition('type', 'booking')
      ->condition('field_booking_status', 'cancelled', '<>')
      ->condition('field_booking_time.value', $fmt($from), '>=')
      ->condition('field_booking_time.value', $fmt($to), '<')
      ->sort('field_booking_time.value')
      ->execute();
    return $this->nodeStorage()->loadMultiple($ids);
  }

  /**
   * Other live bookings for the same one-at-a-time supplier that overlap.
   *
   * @return \Drupal\node\NodeInterface[]
   */
  public function clashes(NodeInterface $booking): array {
    $supplier = $booking->get('field_supplier')->entity;
    if (!$supplier instanceof NodeInterface || !$supplier->hasField('field_check_clashes') || !$supplier->get('field_check_clashes')->value) {
      return [];
    }
    if ($booking->get('field_booking_status')->value === 'cancelled') {
      return [];
    }
    $time = $booking->get('field_booking_time')->first();
    if (!$time || empty($time->value) || empty($time->end_value)) {
      return [];
    }
    // Stored values are all UTC in Y-m-d\TH:i:s, so string comparison works.
    $query = $this->nodeStorage()->getQuery()
      ->accessCheck(FALSE)
      ->condition('type', 'booking')
      ->condition('field_supplier', $supplier->id())
      ->condition('field_booking_status', 'cancelled', '<>')
      ->condition('field_booking_time.value', $time->end_value, '<')
      ->condition('field_booking_time.end_value', $time->value, '>');
    if (!$booking->isNew()) {
      $query->condition('nid', $booking->id(), '<>');
    }
    return $this->nodeStorage()->loadMultiple($query->execute());
  }

  /**
   * Plain-language list of what still needs doing for a funeral.
   *
   * @return string[]
   */
  public function outstanding(NodeInterface $case): array {
    $status = $case->get('field_case_status')->value;
    if (in_array($status, ['completed', 'cancelled'], TRUE)) {
      return [];
    }

    $items = [];
    if ($case->get('field_funeral_date')->isEmpty()) {
      $items[] = (string) $this->t('No funeral date set');
    }
    if ($case->get('field_contacts')->isEmpty()) {
      $items[] = (string) $this->t('No family contact added');
    }

    $bookings = $this->bookingsForCase($case, FALSE);
    $types = array_map(fn(NodeInterface $b) => $this->supplierType($b), $bookings);

    if (!array_intersect($types, SupplierTypes::OFFICIANT)) {
      $items[] = (string) $this->t('No officiant booked');
    }
    if (!array_intersect($types, SupplierTypes::HEARSE)) {
      $items[] = (string) $this->t('No hearse booked');
    }
    $disposal = $case->get('field_disposal')->value;
    if ($disposal === 'cremation' && !in_array('crematorium', $types, TRUE)) {
      $items[] = (string) $this->t('No crematorium booked');
    }
    if ($disposal === 'burial' && !in_array('cemetery', $types, TRUE)) {
      $items[] = (string) $this->t('No cemetery booked');
    }

    $unconfirmed = array_filter($bookings, fn(NodeInterface $b) => $b->get('field_booking_status')->value !== 'confirmed');
    foreach ($unconfirmed as $booking) {
      $items[] = (string) $this->t('@type (@supplier) is @status', [
        '@type' => $this->supplierTypeLabel($booking),
        '@supplier' => $booking->get('field_supplier')->entity?->label() ?? '?',
        '@status' => mb_strtolower($this->listLabel($booking, 'field_booking_status')),
      ]);
    }
    return $items;
  }

  /**
   * The funeral's day-by-day running order: bookings plus itinerary items.
   *
   * @param bool $driver
   *   Only what drivers need: vehicles, places and in-house itinerary items.
   *
   * @return array[]
   *   Rows keyed: start, end (timestamps or NULL), what, who, phone, where,
   *   notes, quantity, status, type.
   */
  public function timeline(NodeInterface $case, bool $driver = FALSE): array {
    $rows = [];
    foreach ($this->bookingsForCase($case, FALSE) as $booking) {
      $type = $this->supplierType($booking);
      if ($driver && !in_array($type, array_merge(SupplierTypes::VEHICLE, SupplierTypes::PLACE), TRUE)) {
        continue;
      }
      $supplier = $booking->get('field_supplier')->entity;
      $time = $booking->get('field_booking_time')->first();
      $quantity = (int) ($booking->get('field_quantity')->value ?: 1);
      $where = array_filter([
        $booking->get('field_pickup')->value,
        $booking->get('field_dropoff')->value,
      ]);
      $rows[] = [
        'start' => $time?->start_date?->getTimestamp(),
        'end' => $time?->end_date?->getTimestamp(),
        'what' => $this->supplierTypeLabel($booking) . ($quantity > 1 ? ' × ' . $quantity : ''),
        'who' => $supplier?->label() ?? '',
        'phone' => $supplier?->get('field_phone')->value ?? '',
        'where' => implode(' → ', $where),
        'notes' => (string) $booking->get('field_print_notes')->value,
        'quantity' => $quantity,
        'status' => $this->listLabel($booking, 'field_booking_status'),
        'type' => $type,
      ];
    }
    foreach ($case->get('field_itinerary')->referencedEntities() as $item) {
      $rows[] = [
        'start' => $item->get('field_item_time')->date?->getTimestamp(),
        'end' => NULL,
        'what' => (string) $item->get('field_item_what')->value,
        'who' => 'Dixons',
        'phone' => '',
        'where' => (string) $item->get('field_item_where')->value,
        'notes' => (string) $item->get('field_item_notes')->value,
        'quantity' => 1,
        'status' => '',
        'type' => 'in_house',
      ];
    }
    usort($rows, fn(array $a, array $b) => ($a['start'] ?? PHP_INT_MAX) <=> ($b['start'] ?? PHP_INT_MAX));
    return $rows;
  }

  /**
   * Whole days from today until the funeral (negative once it's passed).
   */
  public function daysToGo(NodeInterface $case): ?int {
    $timestamp = $case->get('field_funeral_date')->date?->getTimestamp();
    if ($timestamp === NULL) {
      return NULL;
    }
    $tz = new \DateTimeZone(date_default_timezone_get());
    $today = new \DateTimeImmutable('today', $tz);
    $day = (new \DateTimeImmutable('@' . $timestamp))->setTimezone($tz)->setTime(0, 0);
    return (int) $today->diff($day)->format('%r%a');
  }

  /**
   * Human wording for daysToGo().
   */
  public function daysToGoText(NodeInterface $case): string {
    $days = $this->daysToGo($case);
    return match (TRUE) {
      $days === NULL => (string) $this->t('No date yet'),
      $days === 0 => (string) $this->t('Today'),
      $days === 1 => (string) $this->t('Tomorrow'),
      $days > 1 => (string) $this->t('In @n days', ['@n' => $days]),
      $days === -1 => (string) $this->t('Yesterday'),
      default => (string) $this->t('@n days ago', ['@n' => abs($days)]),
    };
  }

  /**
   * The main family contact, or the first contact if none is marked.
   */
  public function mainContact(NodeInterface $case): ?NodeInterface {
    $contacts = $case->get('field_contacts')->referencedEntities();
    foreach ($contacts as $contact) {
      if ($contact->get('field_main_contact')->value) {
        return $contact;
      }
    }
    return $contacts[0] ?? NULL;
  }

  /**
   * Supplier type key for a booking (taken from its supplier).
   */
  public function supplierType(NodeInterface $booking): string {
    $supplier = $booking->get('field_supplier')->entity;
    return (string) ($supplier?->get('field_supplier_type')->value ?? '');
  }

  /**
   * Supplier type label for a booking.
   */
  public function supplierTypeLabel(NodeInterface $booking): string {
    $supplier = $booking->get('field_supplier')->entity;
    return $supplier ? $this->listLabel($supplier, 'field_supplier_type') : '';
  }

  /**
   * Label of a list_string field's current value.
   */
  public function listLabel(ContentEntityInterface $entity, string $field): string {
    $value = $entity->get($field)->value;
    if ($value === NULL) {
      return '';
    }
    $allowed = $entity->get($field)->getFieldDefinition()->getFieldStorageDefinition()->getSetting('allowed_values');
    return (string) ($allowed[$value] ?? $value);
  }

  /**
   * Format a timestamp in the current user's time zone.
   */
  public function format(?int $timestamp, string $format = 'D j M Y, H:i'): string {
    return $timestamp === NULL ? '' : $this->dateFormatter->format($timestamp, 'custom', $format);
  }

  /**
   * Format a start/end pair, e.g. "Fri 9 Jan, 10:30–11:15".
   */
  public function formatRange(?int $start, ?int $end, string $day_format = 'D j M'): string {
    if ($start === NULL) {
      return '';
    }
    $text = $this->format($start, $day_format . ', H:i');
    if ($end !== NULL && $end > $start) {
      $same_day = $this->format($start, 'Ymd') === $this->format($end, 'Ymd');
      $text .= '–' . $this->format($end, $same_day ? 'H:i' : $day_format . ', H:i');
    }
    return $text;
  }

  protected function nodeStorage() {
    return $this->entityTypeManager->getStorage('node');
  }

  protected function nowStorage(): string {
    return (new \DateTimeImmutable('now', new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE)))
      ->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT);
  }

}

<?php

/**
 * @file
 * Sample data and a smoke test for the Dixons CRM.
 *
 * Run: ddev drush php:script scripts/dixons-sample-data.php
 *
 * Creates clearly-labelled TEST suppliers, a funeral and bookings, then
 * checks that an overlapping hearse booking is refused. Delete the TEST
 * content before go-live.
 */

declare(strict_types=1);

use Drupal\node\Entity\Node;
use Drupal\paragraphs\Entity\Paragraph;
use Drupal\user\Entity\User;

// Drush runs scripts as anonymous, who can't see CRM content by design.
\Drupal::service('account_switcher')->switchTo(User::load(1));

$utc = new DateTimeZone('UTC');
$local = new DateTimeZone(date_default_timezone_get());
$day = (new DateTimeImmutable('+5 days', $local))->setTime(0, 0);
$at = fn(string $time, int $day_offset = 0): string => $day
  ->modify(sprintf('%+d days', $day_offset))
  ->modify($time)
  ->setTimezone($utc)
  ->format('Y-m-d\TH:i:s');

$make = function (array $values): Node {
  $node = Node::create($values + ['status' => 1]);
  $violations = $node->validate();
  if ($violations->count()) {
    foreach ($violations as $v) {
      echo "  ! {$v->getPropertyPath()}: {$v->getMessage()}\n";
    }
    throw new RuntimeException('Sample node failed validation: ' . ($values['title'] ?? $values['type']));
  }
  $node->save();
  echo "  + {$node->bundle()}: {$node->label()} (nid {$node->id()})\n";
  return $node;
};

echo "Suppliers\n";
$hearse = $make(['type' => 'supplier', 'title' => 'TEST Dixons hearse 1', 'field_supplier_type' => 'hearse', 'field_in_house' => 1, 'field_check_clashes' => 1]);
$limos = $make(['type' => 'supplier', 'title' => 'TEST Dixons limousines', 'field_supplier_type' => 'limousine', 'field_in_house' => 1]);
$vicar = $make(['type' => 'supplier', 'title' => 'TEST Revd A. Example', 'field_supplier_type' => 'vicar', 'field_check_clashes' => 1, 'field_phone' => '01706 000000']);
$crem = $make(['type' => 'supplier', 'title' => 'TEST Crematorium', 'field_supplier_type' => 'crematorium', 'field_phone' => '01706 000001']);

echo "Funeral\n";
$contact = $make(['type' => 'contact', 'title' => 'TEST Sam Example', 'field_relationship' => 'Daughter', 'field_main_contact' => 1, 'field_phone' => '07700 900000']);
$viewing = Paragraph::create([
  'type' => 'itinerary_item',
  'field_item_time' => $at('15:00', -1),
  'field_item_what' => 'Family viewing',
  'field_item_where' => 'Dixons chapel of rest',
]);
$leave = Paragraph::create([
  'type' => 'itinerary_item',
  'field_item_time' => $at('10:30'),
  'field_item_what' => 'Cortège leaves family home',
  'field_item_where' => '1 Example Street',
  'field_item_notes' => 'Walk ahead to the end of the street.',
]);
$case = $make([
  'type' => 'funeral_case',
  'title' => 'TEST Jo Example',
  'field_case_status' => 'arranging',
  'field_disposal' => 'cremation',
  'field_funeral_date' => $at('11:00'),
  'field_contacts' => [$contact],
  'field_itinerary' => [$viewing, $leave],
  'field_family_wishes' => "Family flowers only.\nDonations to the hospice.",
]);

echo "Bookings\n";
$make(['type' => 'booking', 'field_funeral' => $case, 'field_supplier' => $hearse, 'field_booking_time' => ['value' => $at('10:15'), 'end_value' => $at('12:30')], 'field_booking_status' => 'confirmed', 'field_pickup' => 'Dixons', 'field_dropoff' => 'Crematorium']);
$make(['type' => 'booking', 'field_funeral' => $case, 'field_supplier' => $limos, 'field_quantity' => 2, 'field_booking_time' => ['value' => $at('10:15'), 'end_value' => $at('12:30')], 'field_booking_status' => 'provisional', 'field_pickup' => '1 Example Street', 'field_dropoff' => 'Crematorium']);
$make(['type' => 'booking', 'field_funeral' => $case, 'field_supplier' => $vicar, 'field_booking_time' => ['value' => $at('11:00'), 'end_value' => $at('11:45')], 'field_booking_status' => 'requested']);
$make(['type' => 'booking', 'field_funeral' => $case, 'field_supplier' => $crem, 'field_booking_time' => ['value' => $at('11:00'), 'end_value' => $at('11:45')], 'field_booking_status' => 'confirmed', 'field_supplier_ref' => 'CR-TEST-1']);

echo "\nSync check:\n";
$case = Node::load($case->id());
$listed = count($case->get('field_bookings')->getValue());
echo $listed === 4 ? "  OK – all 4 bookings appear on the funeral form\n" : "  FAILED – funeral lists $listed of 4 bookings\n";

echo "\nClash check (should be refused):\n";
$clash = Node::create(['type' => 'booking', 'field_funeral' => $case, 'field_supplier' => $hearse, 'field_booking_time' => ['value' => $at('12:00'), 'end_value' => $at('13:00')], 'field_booking_status' => 'requested']);
$violations = $clash->validate();
echo $violations->count() ? "  OK – " . strip_tags((string) $violations[0]->getMessage()) . "\n" : "  FAILED – overlapping hearse booking was allowed\n";

echo "\nOutstanding for {$case->label()}:\n";
foreach (\Drupal::service('dixons_crm.case_info')->outstanding($case) as $item) {
  echo "  - $item\n";
}
echo "\nOpen: /node/{$case->id()}  and  /crm/funeral/{$case->id()}/itinerary\n";

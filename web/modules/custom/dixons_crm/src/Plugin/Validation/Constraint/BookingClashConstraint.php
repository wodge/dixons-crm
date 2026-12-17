<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Refuses overlapping bookings for a one-at-a-time supplier.
 */
#[Constraint(
  id: 'DixonsBookingClash',
  label: new TranslatableMarkup('Supplier booking clash', [], ['context' => 'Validation'])
)]
class BookingClashConstraint extends SymfonyConstraint {

  /**
   * Violation message.
   */
  public string $message = '%supplier is already booked at an overlapping time: @bookings';

}

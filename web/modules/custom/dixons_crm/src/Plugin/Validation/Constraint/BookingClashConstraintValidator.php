<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\dixons_crm\CaseInfo;
use Drupal\node\NodeInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates DixonsBookingClash on a booking's time field.
 */
class BookingClashConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(protected CaseInfo $caseInfo) {}

  public static function create(ContainerInterface $container): static {
    return new static($container->get('dixons_crm.case_info'));
  }

  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof FieldItemListInterface) {
      return;
    }
    $booking = $value->getEntity();
    if (!$booking instanceof NodeInterface || $booking->bundle() !== 'booking') {
      return;
    }
    $clashes = $this->caseInfo->clashes($booking);
    if (!$clashes) {
      return;
    }
    $this->context->addViolation($constraint->message, [
      '%supplier' => $booking->get('field_supplier')->entity?->label() ?? '',
      '@bookings' => implode('; ', array_map(fn(NodeInterface $n) => $n->label(), $clashes)),
    ]);
  }

}

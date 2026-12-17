<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Plugin\Field\FieldWidget;

use Drupal\Core\Datetime\DrupalDateTime;
use Drupal\Core\Field\FieldItemInterface;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItem;
use Drupal\datetime\Plugin\Field\FieldType\DateTimeItemInterface;

/**
 * Tidies half-filled date values before core's widget reads them.
 *
 * When a form is rebuilt by AJAX (e.g. "Add itinerary item" in Paragraphs)
 * a date with no time comes back as an array, and core's DateTimeComputed
 * throws a TypeError. Turn it into a proper stored value, or empty.
 */
trait HalfFilledDateTrait {

  protected function tidyDateProperty(FieldItemInterface $item, string $property): void {
    $value = $item->get($property)->getValue();
    if (!is_array($value)) {
      return;
    }
    $object = $value['object'] ?? NULL;
    if (!$object instanceof DrupalDateTime) {
      $item->set($property, NULL);
      return;
    }
    if ($this->getFieldSetting('datetime_type') === DateTimeItem::DATETIME_TYPE_DATE) {
      $item->set($property, $object->format(DateTimeItemInterface::DATE_STORAGE_FORMAT));
      return;
    }
    $object = clone $object;
    $object->setTimezone(new \DateTimeZone(DateTimeItemInterface::STORAGE_TIMEZONE));
    $item->set($property, $object->format(DateTimeItemInterface::DATETIME_STORAGE_FORMAT));
  }

}

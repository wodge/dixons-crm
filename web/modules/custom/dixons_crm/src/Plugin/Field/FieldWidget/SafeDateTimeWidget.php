<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime\Plugin\Field\FieldWidget\DateTimeDefaultWidget;

/**
 * Core's date and time widget, safe inside Paragraphs and Inline Entity Form.
 */
#[FieldWidget(
  id: 'dixons_datetime',
  label: new TranslatableMarkup('Date and time (Dixons, AJAX-safe)'),
  field_types: ['datetime'],
)]
class SafeDateTimeWidget extends DateTimeDefaultWidget {

  use HalfFilledDateTrait;

  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    if (isset($items[$delta])) {
      $this->tidyDateProperty($items[$delta], 'value');
    }
    return parent::formElement($items, $delta, $element, $form, $form_state);
  }

}

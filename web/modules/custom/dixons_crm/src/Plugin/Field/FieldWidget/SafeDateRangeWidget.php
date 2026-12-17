<?php

declare(strict_types=1);

namespace Drupal\dixons_crm\Plugin\Field\FieldWidget;

use Drupal\Core\Field\Attribute\FieldWidget;
use Drupal\Core\Field\FieldItemListInterface;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\datetime_range\Plugin\Field\FieldWidget\DateRangeDefaultWidget;

/**
 * Core's date range widget, safe inside Paragraphs and Inline Entity Form.
 */
#[FieldWidget(
  id: 'dixons_daterange',
  label: new TranslatableMarkup('Date and time range (Dixons, AJAX-safe)'),
  field_types: ['daterange'],
)]
class SafeDateRangeWidget extends DateRangeDefaultWidget {

  use HalfFilledDateTrait;

  public function formElement(FieldItemListInterface $items, $delta, array $element, array &$form, FormStateInterface $form_state) {
    if (isset($items[$delta])) {
      $this->tidyDateProperty($items[$delta], 'value');
      $this->tidyDateProperty($items[$delta], 'end_value');
    }
    return parent::formElement($items, $delta, $element, $form, $form_state);
  }

}

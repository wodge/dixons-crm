<?php

declare(strict_types=1);

namespace Drupal\dixons_crm;

/**
 * Groups of supplier type keys (see field_supplier_type allowed values).
 */
final class SupplierTypes {

  /**
   * Whoever leads the service.
   */
  public const OFFICIANT = ['vicar', 'priest', 'humanist', 'celebrant'];

  /**
   * Whatever carries the coffin.
   */
  public const HEARSE = ['hearse', 'horse_carriage', 'motorcycle_hearse'];

  /**
   * Everything a driver needs to know about.
   */
  public const VEHICLE = ['hearse', 'horse_carriage', 'motorcycle_hearse', 'limousine'];

  /**
   * Places a driver has to get to.
   */
  public const PLACE = ['crematorium', 'cemetery', 'venue', 'wake_venue'];

}

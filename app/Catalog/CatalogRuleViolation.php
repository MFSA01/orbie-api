<?php

namespace App\Catalog;

use DomainException;

/**
 * A catalog change that must not be saved. The message is shown to the admin.
 */
class CatalogRuleViolation extends DomainException {}

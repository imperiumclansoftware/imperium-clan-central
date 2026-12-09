<?php

declare(strict_types=1);

namespace App\Plugin\Marketplace;

use App\I18n\TranslatableException;
use App\I18n\TranslatableExceptionTrait;

/** Market injoignable ou réponse non conforme au contrat (docs/plugins/marketplace-api.md). */
final class MarketplaceException extends \RuntimeException implements TranslatableException
{
    use TranslatableExceptionTrait;
}

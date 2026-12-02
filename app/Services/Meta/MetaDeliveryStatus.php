<?php

declare(strict_types=1);

namespace App\Services\Meta;

/** Internal delivery outcome; never included in the public lead receipt. */
enum MetaDeliveryStatus: string
{
    case Disabled = 'disabled';
    case ConsentRequired = 'consent_required';
    case LanguageExcluded = 'language_excluded';
    case InvalidConfiguration = 'invalid_configuration';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Unavailable = 'unavailable';
}

<?php

declare(strict_types=1);

namespace App\Module\AccountCentre\Service;

/**
 * AC02-C: uitkomst van een intrekpoging.
 */
enum WithdrawResult: string
{
    /** De aanvraag stond open en is nu ingetrokken. */
    case WITHDRAWN = 'withdrawn';

    /** De aanvraag was al ingetrokken: er is niets gewijzigd (idempotent). */
    case ALREADY_WITHDRAWN = 'already_withdrawn';

    /** De aanvraag is (eventueel gelijktijdig) al geaccepteerd of afgewezen: er is niets gewijzigd. */
    case ALREADY_PROCESSED = 'already_processed';

    /** Ongeldig of onbekend id. */
    case NOT_FOUND = 'not_found';

    /** De aanvraag hoort bij een ander profiel. */
    case FORBIDDEN = 'forbidden';
}

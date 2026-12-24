<?php

declare(strict_types=1);

namespace Network;

use Illuminate\Validation\Rule;
use Pterodactyl\Extensions\Fields;

/** What the owner says about one egg, on the page of that egg. */
final class EggFields extends Fields
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Empty: found out from the egg itself.
        return ['role' => ['nullable', Rule::in(Roles::ALL)]];
    }
}

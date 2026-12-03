<?php

namespace App\Services\Sync;

class Fingerprint
{
    /**
     * Stable hash of a canonical record: keys sorted, values already
     * normalised to trimmed strings by the adapters and the mapper.
     */
    public static function of(array $canonical): string
    {
        $data = $canonical;
        ksort($data);

        return md5(json_encode($data));
    }
}

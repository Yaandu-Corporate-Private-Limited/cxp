<?php

namespace App\Modules\Cases;

interface EvidenceScanner
{
    public function clean(string $contents): bool;
}

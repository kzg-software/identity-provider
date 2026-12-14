<?php

namespace App\Auth\Kerberos;

final class KeytabEntry
{
    /**
     * @param  list<string>  $components  z. B. ["HTTP", "auth.firma.local"]
     */
    public function __construct(
        public readonly string $realm,
        public readonly array $components,
        public readonly int $nameType,
        public readonly int $kvno,
        public readonly int $etype,
        public readonly string $key,
        public readonly int $timestamp = 0,
    ) {}

    public function principal(): string
    {
        return implode('/', $this->components).'@'.$this->realm;
    }
}

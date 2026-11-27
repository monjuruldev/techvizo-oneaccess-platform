<?php
declare(strict_types=1);

namespace ShieldPass\Connect\Api;

interface ConnectorInterface
{
    /**
     * @return array<string, mixed>
     */
    public function verify(): array;

    /**
     * @return array<string, mixed>
     */
    public function health(): array;

    /**
     * @return array<string, mixed>
     */
    public function revoke(): array;

    /**
     * @return array<string, mixed>
     */
    public function restore(): array;

    /**
     * @return array<string, mixed>
     */
    public function provisionUser(): array;

    /**
     * @return array<string, mixed>
     */
    public function rotateSecret(): array;

    /**
     * @return array<string, mixed>
     */
    public function disconnect(): array;
}

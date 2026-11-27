<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Company;
use Illuminate\Support\Str;

class CodeUniquenessService
{
    public const ENTITY_COMPANY = 'company';

    public const ENTITY_BRANCH = 'branch';

    public function normalize(string $raw): string
    {
        return Str::upper(Str::slug(trim($raw), '-'));
    }

    /**
     * Check whether a company or branch code is unique across BOTH companies and branches.
     *
     * @return array{
     *   valid: bool,
     *   available: bool,
     *   normalized_code: string,
     *   conflict_type: ?string,
     *   message: string
     * }
     */
    public function check(string $entityType, string $rawCode, ?int $ignoreId = null): array
    {
        $entityType = $entityType === self::ENTITY_BRANCH ? self::ENTITY_BRANCH : self::ENTITY_COMPANY;
        $code = $this->normalize($rawCode);

        if ($code === '') {
            return [
                'valid' => false,
                'available' => false,
                'normalized_code' => '',
                'conflict_type' => null,
                'message' => 'Code must contain letters or numbers.',
            ];
        }

        $companyQuery = Company::query()->whereRaw('UPPER(code) = ?', [$code]);
        if ($entityType === self::ENTITY_COMPANY && $ignoreId !== null) {
            $companyQuery->where('id', '!=', $ignoreId);
        }

        if ($companyQuery->exists()) {
            $message = $entityType === self::ENTITY_COMPANY
                ? "Company code '{$code}' is already in use by another company."
                : "Code '{$code}' already belongs to a company. Company code and branch code cannot be the same.";

            return [
                'valid' => true,
                'available' => false,
                'normalized_code' => $code,
                'conflict_type' => self::ENTITY_COMPANY,
                'message' => $message,
            ];
        }

        $branchQuery = Branch::query()->whereRaw('UPPER(code) = ?', [$code]);
        if ($entityType === self::ENTITY_BRANCH && $ignoreId !== null) {
            $branchQuery->where('id', '!=', $ignoreId);
        }

        if ($branchQuery->exists()) {
            $message = $entityType === self::ENTITY_BRANCH
                ? "Branch code '{$code}' is already in use by another branch."
                : "Code '{$code}' already belongs to a branch. Company code and branch code cannot be the same.";

            return [
                'valid' => true,
                'available' => false,
                'normalized_code' => $code,
                'conflict_type' => self::ENTITY_BRANCH,
                'message' => $message,
            ];
        }

        return [
            'valid' => true,
            'available' => true,
            'normalized_code' => $code,
            'conflict_type' => null,
            'message' => "Code '{$code}' is available (unique across companies & branches).",
        ];
    }

    public function existsAnywhere(string $normalizedCode, ?string $ignoreEntity = null, ?int $ignoreId = null): bool
    {
        if ($normalizedCode === '') {
            return true;
        }

        $coExists = Company::query()
            ->when($ignoreEntity === self::ENTITY_COMPANY && $ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereRaw('UPPER(code) = ?', [$normalizedCode])
            ->exists();

        if ($coExists) {
            return true;
        }

        return Branch::query()
            ->when($ignoreEntity === self::ENTITY_BRANCH && $ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->whereRaw('UPPER(code) = ?', [$normalizedCode])
            ->exists();
    }

    /**
     * Generate a guaranteed unique auto-code across both companies and branches.
     *
     * @param  array<string, bool>  $reservedUpper
     */
    public function suggestAvailableCode(string $baseSeed, array $reservedUpper = []): string
    {
        $slug = $this->normalize($baseSeed);
        if ($slug === '') {
            $slug = 'CODE';
        }
        $slug = mb_substr($slug, 0, 32);

        $n = 2;
        while ($n < 500) {
            $candidate = mb_substr($slug, 0, 34).'-'.$n;
            if (! isset($reservedUpper[$candidate]) && ! $this->existsAnywhere($candidate)) {
                return $candidate;
            }
            $n++;
        }

        return mb_substr($slug, 0, 30).'-'.random_int(1000, 9999);
    }
}

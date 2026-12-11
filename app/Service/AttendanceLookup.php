<?php

declare(strict_types=1);

namespace App\Service;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Batch lookup of attendance markers for exports, so a detailed export with
 * thousands of rows does not run one query per row.
 */
class AttendanceLookup
{
    /**
     * @var array<string, string>
     */
    private array $cache = [];

    private bool $loaded = false;

    /**
     * @return array<string, string>
     */
    private function load(): array
    {
        if ($this->loaded) {
            return $this->cache;
        }

        /** @var Collection<int, object{member_id: string, date: string, status: string}> $rows */
        $rows = DB::table('attendances')
            ->select(['member_id', 'date', 'status'])
            ->get();

        foreach ($rows as $row) {
            $this->cache[$row->member_id.'|'.Carbon::parse($row->date)->format('Y-m-d')] = (string) $row->status;
        }
        $this->loaded = true;

        return $this->cache;
    }

    public function statusFor(string $memberId, string $date): ?string
    {
        return $this->load()[$memberId.'|'.$date] ?? null;
    }
}

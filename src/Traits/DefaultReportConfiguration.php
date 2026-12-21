<?php

namespace Deifhelt\LaravelReports\Traits;

use Illuminate\Support\Collection;

trait DefaultReportConfiguration
{
    public function shouldValidateLimit(): bool
    {
        return false;
    }

    /**
     * @return string|array<int, float|int>
     */
    public function paper(): string|array
    {
        return 'letter';
    }

    public function orientation(): string
    {
        return 'portrait';
    }

    /**
     * @param  Collection<int|string, mixed>  $data
     * @return array<string, mixed>
     */
    public function viewData(Collection $data): array
    {
        return [
            'data' => $data,
        ];
    }

    /**
     * @param  Collection<int|string, mixed>  $data
     * @return array<string, mixed>
     */
    public function summary(Collection $data): array
    {
        return [];
    }
}

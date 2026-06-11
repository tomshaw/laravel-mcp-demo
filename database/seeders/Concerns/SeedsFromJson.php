<?php

namespace Database\Seeders\Concerns;

use Illuminate\Support\Facades\DB;
use RuntimeException;

trait SeedsFromJson
{
    /**
     * Insert rows from a normalized JSON seed file into the given table,
     * stamping timestamps and chunking to stay within bind-parameter limits.
     */
    protected function seedFromJson(string $table, string $file): void
    {
        $path = database_path("seeders/data/{$file}");
        $contents = file_get_contents($path);

        if ($contents === false) {
            throw new RuntimeException("Unable to read seed file: {$path}");
        }

        /** @var array<int, array<string, mixed>> $rows */
        $rows = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);

        $timestamp = now()->toDateTimeString();

        $rows = array_map(static fn (array $row): array => [
            ...$row,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ], $rows);

        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }
}

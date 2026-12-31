<?php

namespace Doppar\Embeds\Drivers;

use Doppar\Embeds\Contracts\VectorIndexDriver;
use Phaseolies\Support\Facades\DB;

class PgVectorDriver implements VectorIndexDriver
{
    /**
     * Store (or replace) the vector for one model's embedded attribute.
     *
     * @param string $modelClass
     * @param string $attribute
     * @param int|string $id
     * @param array<int, float> $vector
     * @return void
     */
    public function index(string $modelClass, string $attribute, int|string $id, array $vector): void
    {
        DB::connection($this->connection())->execute(
            'INSERT INTO embedding_vectors (embeddable_type, embeddable_id, attribute, vector, updated_at)
             VALUES (?, ?, ?, ?::vector, now())
             ON CONFLICT (embeddable_type, embeddable_id, attribute)
             DO UPDATE SET vector = EXCLUDED.vector, updated_at = now()',
            [$modelClass, (string) $id, $attribute, $this->toVectorLiteral($vector)]
        );
    }

    /**
     * Remove a stored vector, e.g. when the embedded column is cleared.
     *
     * @param string $modelClass
     * @param string $attribute
     * @param int|string $id
     * @return void
     */
    public function forget(string $modelClass, string $attribute, int|string $id): void
    {
        DB::connection($this->connection())->execute(
            'DELETE FROM embedding_vectors
             WHERE embeddable_type = ? AND embeddable_id = ? AND attribute = ?',
            [$modelClass, (string) $id, $attribute]
        );
    }

    /**
     * Run a nearest-neighbour search using pgvector's `<=>` cosine-distance
     * operator, returning the closest matches' ids — Postgres does the
     * ranking, not PHP.
     *
     * @param string $modelClass
     * @param string $attribute
     * @param array<int, float> $queryVector
     * @param int $limit
     * @return list<string>
     */
    public function search(string $modelClass, string $attribute, array $queryVector, int $limit): array
    {
        return array_map('strval', array_keys($this->nearest($modelClass, $attribute, $queryVector, $limit)));
    }

    /**
     * Get the ids of the closest matches with their cosine similarity, the most similar first
     *
     * @param string $modelClass
     * @param string $attribute
     * @param array<int, float> $queryVector
     * @param int $limit
     * @return array<int|string, float>
     */
    public function nearest(string $modelClass, string $attribute, array $queryVector, int $limit): array
    {
        $connection = DB::connection($this->connection());
        $vector = $this->toVectorLiteral($queryVector);

        $connection->query("SELECT set_config('hnsw.ef_search', ?, false)", [(string) min(1000, max(40, $limit))]);

        $rows = $connection->query(
            'SELECT embeddable_id, 1 - (vector <=> ?::vector) AS score FROM embedding_vectors
             WHERE embeddable_type = ? AND attribute = ?
             ORDER BY vector <=> ?::vector
             LIMIT ?',
            [$vector, $modelClass, $attribute, $vector, $limit]
        );

        $scores = [];

        foreach ($rows as $row) {
            $scores[(string) $row->embeddable_id] = (float) $row->score;
        }

        return $scores;
    }

    /**
     * Render a vector as the bracketed text literal pgvector accepts for
     * an `::vector` cast, e.g. "[0.1,-0.2,0.3]".
     *
     * @param array<int, float> $vector
     * @return string
     */
    protected function toVectorLiteral(array $vector): string
    {
        return '[' . implode(',', $vector) . ']';
    }

    /**
     * The database connection this driver should use, or null to fall
     * back to the application's default connection.
     *
     * @return string|null
     */
    protected function connection(): ?string
    {
        return config('embeds.connections.pgvector');
    }
}

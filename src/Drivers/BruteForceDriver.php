<?php

namespace Doppar\Embeds\Drivers;

use Doppar\Embeds\Embedding;
use Doppar\Embeds\Vector;
use Doppar\Embeds\Contracts\VectorIndexDriver;

class BruteForceDriver implements VectorIndexDriver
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
        Embedding::updateOrCreate(
            [
                'embeddable_type' => $modelClass,
                'embeddable_id' => (string) $id,
                'attribute' => $attribute,
            ],
            [
                'vector' => json_encode(array_map(static fn(float $number): float => round($number, 6), $vector)),
            ]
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
        Embedding::where('embeddable_type', $modelClass)
            ->where('embeddable_id', (string) $id)
            ->where('attribute', $attribute)
            ->delete();
    }

    /**
     * Rank every stored vector for this model class and attribute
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
        $scores = [];

        Embedding::where('embeddable_type', $modelClass)
            ->where('attribute', $attribute)
            ->cursor(function ($row) use (&$scores, $queryVector): void {
                $scores[$row->embeddable_id] = Vector::cosineSimilarity($queryVector, json_decode($row->vector, true) ?? []);
            });

        arsort($scores);

        return array_slice($scores, 0, $limit, true);
    }
}

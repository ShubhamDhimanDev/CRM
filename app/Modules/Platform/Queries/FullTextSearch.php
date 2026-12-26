<?php

namespace App\Modules\Platform\Queries;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;

/**
 * Text search that works on MySQL, MariaDB and SQLite (DES-0007 K11,
 * ADR-0010). MySQL and MariaDB use a FULLTEXT index in boolean mode,
 * SQLite `LIKE`. A search is a set of probes: queries that each select an
 * `id` through one index, joined by `whereFoundBy()`.
 */
class FullTextSearch
{
    /**
     * The longest term searched for; the rest is cut off.
     */
    public const int MAX_LENGTH = 100;

    private const int MAX_WORDS = 8;

    /**
     * InnoDB's default `innodb_ft_min_token_size`: shorter words are not in
     * the index.
     */
    private const int MIN_WORD_LENGTH = 3;

    /**
     * InnoDB's default stopwords of three letters and more, which are not in
     * the index either. Some are names, such as "Will".
     */
    private const array STOPWORDS = ['about', 'are', 'com', 'for', 'from', 'how', 'that', 'the', 'this', 'was', 'what', 'when', 'where', 'who', 'will', 'with', 'und', 'www'];

    /**
     * The term without surrounding and repeated spaces, cut to the limit.
     */
    public static function clean(string $term): string
    {
        return trim(mb_substr(Str::squish($term), 0, self::MAX_LENGTH));
    }

    /**
     * Rows whose column has every word of the term, each at least as the
     * start of a word. Only letters, digits and underscores reach MySQL, so
     * no character of the term acts as a boolean-mode operator.
     *
     * Words MySQL does not index are matched with `LIKE`: inside the rows
     * the other words found, or as the start of the column when there are
     * no others.
     *
     * @param  literal-string  $column
     */
    public function words(QueryBuilder $query, string $column, string $term): QueryBuilder
    {
        $words = $this->split($term);

        if ($words === []) {
            return $query->whereRaw('1 = 0');
        }

        $connection = $query->getConnection();

        if ($connection instanceof Connection && in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            $indexed = array_filter($words, fn (string $word): bool => mb_strlen($word) >= self::MIN_WORD_LENGTH && ! in_array(mb_strtolower($word), self::STOPWORDS, true));

            if ($indexed === []) {
                return $this->prefix($query, $column, $term);
            }

            $query->whereFullText($column, implode(' ', array_map(fn (string $word): string => "+{$word}*", $indexed)), ['mode' => 'boolean']);
            $words = array_diff($words, $indexed);
        }

        foreach ($words as $word) {
            $this->like($query, $column, '%'.$this->escape($word).'%');
        }

        return $query;
    }

    /**
     * Rows whose column starts with the text, through the column's index.
     *
     * @param  literal-string  $column
     */
    public function prefix(QueryBuilder $query, string $column, string $text): QueryBuilder
    {
        return $this->like($query, $column, $this->escape(self::clean($text)).'%');
    }

    /**
     * Limits the query to the ids any of the probes finds. The union is a
     * derived table, which MySQL reads once instead of once per row.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  non-empty-list<QueryBuilder>  $probes  Each selects one column, `id`
     */
    public function whereFoundBy(Builder $query, array $probes): void
    {
        $query->whereIn($query->getModel()->getQualifiedKeyName(), $this->foundIds($probes));
    }

    /**
     * The ids any of the probes finds, for a `whereIn`.
     *
     * @param  non-empty-list<QueryBuilder>  $probes
     */
    public function foundIds(array $probes): QueryBuilder
    {
        $union = array_shift($probes);

        foreach ($probes as $probe) {
            $union->union($probe);
        }

        return $union->newQuery()->select('search_hits.id')->fromSub($union, 'search_hits');
    }

    /**
     * @return list<string>
     */
    private function split(string $term): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}_]+/u', self::clean($term), -1, PREG_SPLIT_NO_EMPTY);

        return $words === false ? [] : array_slice(array_values(array_unique($words)), 0, self::MAX_WORDS);
    }

    /**
     * @param  literal-string  $column
     */
    private function like(QueryBuilder $query, string $column, string $pattern): QueryBuilder
    {
        return $query->whereRaw($column." like ? escape '!'", [$pattern]);
    }

    private function escape(string $text): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $text);
    }
}

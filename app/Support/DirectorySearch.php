<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/**
 * Search and sort for the admin people lists (organizers, customers).
 *
 * Search: every word typed must appear in at least one of the given columns,
 * ignoring upper/lower case on every database (Postgres LIKE is case-sensitive),
 * so "dera osuji" finds a person whose first and last name are in different
 * columns. % and _ are matched literally (escaped with !, which every database accepts).
 */
class DirectorySearch
{
  public const SORTS = ['newest', 'oldest', 'az', 'za'];

  /**
   * @param  string[]  $columns  columns on the model's own table
   * @param  array<string, string[]>  $related  relation => columns, matched with whereHas
   */
  public static function apply(Builder $query, string $search, array $columns, array $related = []): Builder
  {
    $words = array_slice(array_values(array_filter(preg_split('/\s+/u', mb_strtolower(trim($search))) ?: [], 'strlen')), 0, 6);

    foreach ($words as $word) {
      $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $word) . '%';
      $query->where(function (Builder $any) use ($columns, $related, $like) {
        foreach ($columns as $column) {
          $any->orWhereRaw('LOWER(' . $any->getQuery()->getGrammar()->wrap($column) . ") LIKE ? ESCAPE '!'", [$like]);
        }
        foreach ($related as $relation => $relatedColumns) {
          $any->orWhereHas($relation, function (Builder $rel) use ($relatedColumns, $like) {
            $rel->where(function (Builder $inner) use ($relatedColumns, $like) {
              foreach ($relatedColumns as $column) {
                $inner->orWhereRaw('LOWER(' . $inner->getQuery()->getGrammar()->wrap($column) . ") LIKE ? ESCAPE '!'", [$like]);
              }
            });
          });
        }
      });
    }

    return $query;
  }

  /** @param  string[]  $nameColumns  columns that make up the display name, in order */
  public static function sort(Builder $query, ?string $sort, array $nameColumns): Builder
  {
    $grammar = $query->getQuery()->getGrammar();
    $table = $query->getModel()->getTable();

    switch ($sort) {
      case 'oldest':
        return $query->orderBy($table . '.id');
      case 'az':
      case 'za':
        $direction = $sort === 'az' ? 'asc' : 'desc';
        foreach ($nameColumns as $column) {
          $query->orderByRaw('LOWER(COALESCE(' . $grammar->wrap($table . '.' . $column) . ", '')) " . $direction);
        }

        return $query->orderBy($table . '.id');
      default:
        return $query->orderByDesc($table . '.id');
    }
  }
}

<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\Contracts;

use Illuminate\Database\Eloquent\Model;
use Zarbinco\AccessCenter\Data\Person;

/**
 * Who the people are: how to find them and how to show them.
 */
interface PeopleDirectory
{
    /**
     * The model that holds roles, such as App\Models\User.
     *
     * @return class-string<Model>
     */
    public function model(): string;

    /**
     * The people with these ids, keyed by id. Unknown ids are left out.
     *
     * @param  list<int|string>  $ids
     * @return array<int|string, Person>
     */
    public function find(array $ids): array;

    /**
     * People who match a search term, for adding someone to a role.
     *
     * @return list<Person>
     */
    public function search(string $term, int $limit = 8): array;
}

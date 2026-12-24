<?php

declare(strict_types=1);

namespace Zarbinco\AccessCenter\People;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Zarbinco\AccessCenter\AccessCenter;
use Zarbinco\AccessCenter\Contracts\PeopleDirectory;
use Zarbinco\AccessCenter\Data\Person;

/**
 * The default directory: the user model of the managed guard, with the name
 * and contact columns from config('access-center.people').
 */
final class EloquentPeopleDirectory implements PeopleDirectory
{
    public function __construct(
        private readonly Repository $config,
        private readonly AccessCenter $accessCenter,
    ) {}

    public function model(): string
    {
        $model = $this->config->get('access-center.people.model');

        if (! is_string($model) || $model === '') {
            $provider = $this->config->get('auth.guards.'.$this->accessCenter->guard().'.provider');
            $model = is_string($provider) ? $this->config->get('auth.providers.'.$provider.'.model') : null;
        }

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            throw new LogicException('The Access Center cannot find the user model. Set people.model in config/access-center.php.');
        }

        return $model;
    }

    public function find(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $instance = $this->instance();
        $people = [];

        foreach ($instance->newQuery()->whereKey($ids)->get($this->columns($instance)) as $model) {
            $person = $this->person($model);
            $people[$person->id] = $person;
        }

        return $people;
    }

    public function search(string $term, int $limit = 8): array
    {
        $term = trim(mb_substr($term, 0, 100));

        if (mb_strlen($term) < 2) {
            return [];
        }

        $instance = $this->instance();
        $like = '%'.addcslashes($term, '\\%_').'%';
        $name = $this->nameColumn();
        $contact = $this->contactColumn();
        $masked = $this->masked();

        return array_values($instance->newQuery()
            ->where(static function (Builder $query) use ($name, $contact, $like, $masked, $term): void {
                // whereLike ignores letter case in every database
                // (PostgreSQL's LIKE does not by itself).
                $query->whereLike($name, $like);

                if ($contact === null) {
                    return;
                }

                // A masked contact is found only by the whole of it, so a
                // search cannot spell it out one letter at a time.
                if ($masked) {
                    $query->orWhereIn($contact, array_values(array_unique([$term, mb_strtolower($term)])));
                } else {
                    $query->orWhereLike($contact, $like);
                }
            })
            ->orderBy($name)
            ->orderBy($instance->getKeyName())
            ->limit(max(1, $limit))
            ->get($this->columns($instance))
            ->map(fn (Model $model): Person => $this->person($model))
            ->all());
    }

    private function masked(): bool
    {
        return $this->config->get('access-center.people.mask_contact', true) !== false;
    }

    private function person(Model $model): Person
    {
        $key = $model->getKey();
        $contact = $this->contactColumn() === null ? null : $model->getAttribute($this->contactColumn());
        $contact = is_string($contact) && $contact !== '' ? $contact : null;

        if ($contact !== null && $this->masked()) {
            $contact = ContactMask::mask($contact);
        }

        return new Person(
            id: is_int($key) || is_string($key) ? $key : (string) $key,
            name: (string) $model->getAttribute($this->nameColumn()),
            contact: $contact,
        );
    }

    private function instance(): Model
    {
        $model = $this->model();

        return new $model;
    }

    /**
     * @return list<string>
     */
    private function columns(Model $instance): array
    {
        return array_values(array_filter([$instance->getKeyName(), $this->nameColumn(), $this->contactColumn()]));
    }

    private function nameColumn(): string
    {
        $column = $this->config->get('access-center.people.name');

        return is_string($column) && $column !== '' ? $column : 'name';
    }

    private function contactColumn(): ?string
    {
        $column = $this->config->get('access-center.people.contact');

        return is_string($column) && $column !== '' ? $column : null;
    }
}

<?php

declare(strict_types=1);

use Workbench\App\Models\User;
use Zarbinco\AccessCenter\Contracts\PeopleDirectory;
use Zarbinco\AccessCenter\Data\Person;
use Zarbinco\AccessCenter\Exceptions\InvalidConfigurationException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\People\ContactMask;
use Zarbinco\AccessCenter\People\EloquentPeopleDirectory;

it('finds the user model of the managed guard', function (): void {
    expect(AccessCenter::peopleDirectory())->toBeInstanceOf(EloquentPeopleDirectory::class)
        ->and(AccessCenter::peopleDirectory()->model())->toBe(User::class);
});

it('uses the configured model', function (): void {
    config(['auth.providers.users.model' => 'App\\Models\\Missing', 'access-center.people.model' => User::class]);

    expect(AccessCenter::peopleDirectory()->model())->toBe(User::class);
});

it('explains when it cannot find a user model', function (): void {
    config(['auth.providers.users.model' => null]);

    expect(fn () => AccessCenter::peopleDirectory()->model())->toThrow(LogicException::class, 'Set people.model');
});

it('finds people by id with masked contact details', function (): void {
    $admin = samplePerson('admin@example.com');
    $editor = samplePerson('editor@example.com');

    $people = AccessCenter::peopleDirectory()->find([$editor->id, $admin->id, 999]);

    expect($people)->toHaveCount(2)
        ->and($people[$admin->id])->toEqual(new Person($admin->id, 'Sara Admin', 'a***@example.com'))
        ->and($people[$editor->id]->contact)->toBe('e***@example.com')
        ->and(AccessCenter::peopleDirectory()->find([]))->toBe([]);
});

it('shows contact details unmasked when asked to', function (): void {
    config(['access-center.people.mask_contact' => false]);
    $admin = samplePerson('admin@example.com');

    expect(AccessCenter::peopleDirectory()->find([$admin->id])[$admin->id]->contact)->toBe('admin@example.com');
});

it('shows no contact details when no column is set', function (): void {
    config(['access-center.people.contact' => null]);
    $admin = samplePerson('admin@example.com');

    expect(AccessCenter::peopleDirectory()->find([$admin->id])[$admin->id]->contact)->toBeNull();
});

it('searches by name and contact', function (): void {
    config(['access-center.people.mask_contact' => false]);
    samplePerson('admin@example.com');

    $byName = AccessCenter::peopleDirectory()->search('editor');
    $byContact = AccessCenter::peopleDirectory()->search('newcomer@');

    expect(array_map(fn (Person $person): string => $person->name, $byName))->toBe(['Reza Editor'])
        ->and(array_map(fn (Person $person): string => $person->name, $byContact))->toBe(['Nora Newcomer']);
});

it('finds a masked contact only by the whole of it', function (): void {
    samplePerson('admin@example.com');
    $names = fn (string $term): array => array_map(fn (Person $person): string => $person->name, AccessCenter::peopleDirectory()->search($term));

    expect($names('newcomer@'))->toBe([])
        ->and($names('@example.com'))->toBe([])
        ->and($names(' Newcomer@Example.com '))->toBe(['Nora Newcomer'])
        ->and($names('newcomer'))->toBe(['Nora Newcomer'], 'the name still matches in part');
});

it('treats search wildcards as text and ignores short terms', function (): void {
    samplePerson('admin@example.com');

    expect(AccessCenter::peopleDirectory()->search('%'))->toBe([])
        ->and(AccessCenter::peopleDirectory()->search('%%'))->toBe([])
        ->and(AccessCenter::peopleDirectory()->search('_a'))->toBe([])
        ->and(AccessCenter::peopleDirectory()->search('  a '))->toBe([]);
});

it('limits search results', function (): void {
    config(['access-center.people.mask_contact' => false]);
    samplePerson('admin@example.com');

    expect(AccessCenter::peopleDirectory()->search('example', 2))->toHaveCount(2);
});

it('accepts a directory class or instance', function (): void {
    $directory = new class implements PeopleDirectory
    {
        public function model(): string
        {
            return User::class;
        }

        public function find(array $ids): array
        {
            return [];
        }

        public function search(string $term, int $limit = 8): array
        {
            return [new Person(1, 'Someone')];
        }
    };

    AccessCenter::people($directory);
    expect(AccessCenter::peopleDirectory()->search('x'))->toHaveCount(1);

    AccessCenter::people(stdClass::class);
    expect(fn () => AccessCenter::peopleDirectory())->toThrow(InvalidConfigurationException::class);
});

it('masks contact details', function (string $contact, string $masked): void {
    expect(ContactMask::mask($contact))->toBe($masked);
})->with([
    ['sara@example.com', 's***@example.com'],
    ['s@example.com', 's***@example.com'],
    ['09121234567', '091******67'],
    ['+44 20 7946 0958', '+44***********58'],
    ['12345', '1**45'],
    ['1234', '****'],
    ['', ''],
]);

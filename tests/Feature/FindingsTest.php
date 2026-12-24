<?php

declare(strict_types=1);

use Livewire\Livewire;
use Zarbinco\AccessCenter\Contracts\FindingCheck;
use Zarbinco\AccessCenter\Data\Finding;
use Zarbinco\AccessCenter\Data\Snapshot;
use Zarbinco\AccessCenter\Exceptions\InvalidConfigurationException;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Livewire\Page;

final class PeopleWithoutRolesCheck implements FindingCheck
{
    public function findings(Snapshot $snapshot): iterable
    {
        foreach ($snapshot->people as $person) {
            if ($person['roles'] === []) {
                yield Finding::warning('no-role:'.$person['id'], $person['name'].' has no role.')->forPerson($person['id']);
            }
        }

        yield Finding::notice('roles', count($snapshot->roles).' roles.');
    }
}

it('describes a finding for the page', function (): void {
    expect(Finding::warning('a', 'Look.')->forRole(3)->toArray())->toBe([
        'key' => 'a', 'message' => 'Look.', 'level' => 'warning', 'role' => 3, 'person' => null, 'permission' => null,
    ])->and(Finding::notice('b', 'Note.')->forPermission('posts.view')->toArray())->toMatchArray(['level' => 'notice', 'permission' => 'posts.view'])
        ->and((new Finding('c', 'Odd.', 'loud'))->toArray()['level'])->toBe('notice');
});

it('runs no checks when the app has none', function (): void {
    expect(AccessCenter::checkFindings())->toBe([]);
});

it('runs the checks from the config and from findings(), once per key', function (): void {
    samplePerson('admin@example.com');
    config(['access-center.findings.checks' => [PeopleWithoutRolesCheck::class]]);
    AccessCenter::findings([new PeopleWithoutRolesCheck]);

    $findings = AccessCenter::checkFindings();

    expect(array_map(fn (Finding $finding): string => $finding->key, $findings))->toBe(['roles'])
        ->and($findings[0]->message)->toBe('6 roles.');
});

it('runs no checks when findings are turned off', function (): void {
    config(['access-center.features.findings' => false, 'access-center.findings.checks' => [PeopleWithoutRolesCheck::class]]);

    expect(AccessCenter::checkFindings())->toBe([]);
});

it('explains a check that is not a FindingCheck', function (): void {
    config(['access-center.findings.checks' => [stdClass::class]]);

    expect(fn () => AccessCenter::checkFindings())->toThrow(InvalidConfigurationException::class, 'findings.checks');
});

it('hands the app findings and the super limit to the page', function (): void {
    config(['access-center.findings.checks' => [PeopleWithoutRolesCheck::class], 'access-center.findings.super_people_max' => 1]);

    $html = Livewire::actingAs(samplePerson('admin@example.com'))->test(Page::class)->html();
    $config = clientConfig($html);

    expect($config['findings']['superPeopleMax'])->toBe(1)
        ->and(array_column($config['findings']['app'], 'message'))->toBe(['6 roles.'])
        ->and($html)->toContain('id="ac-findings-sheet"')
        ->and($html)->toContain('class="ac-stat ac-stat-findings"');
});

it('shows no findings tile or panel when findings are turned off', function (): void {
    config(['access-center.features.findings' => false]);

    Livewire::actingAs(samplePerson('admin@example.com'))
        ->test(Page::class)
        ->assertDontSeeHtml('id="ac-findings-sheet"')
        ->assertDontSeeHtml('ac-stat-findings');
});

it('returns fresh app findings after applying changes', function (): void {
    $admin = samplePerson('admin@example.com');
    config(['access-center.findings.checks' => [PeopleWithoutRolesCheck::class]]);

    $page = Livewire::actingAs($admin)
        ->test(Page::class)
        ->call('apply', ['roles' => ['create' => [['key' => 'new-1', 'name' => 'auditor', 'permissions' => []]]]]);

    expect(data_get($page->effects, 'returns.0.findings.app.0.message'))->toBe('7 roles.');
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Zarbinco\AccessCenter\Contracts\RoleDetailsStore;
use Zarbinco\AccessCenter\Data\RoleDetails;
use Zarbinco\AccessCenter\Facades\AccessCenter;
use Zarbinco\AccessCenter\Roles\DatabaseRoleDetailsStore;

it('creates its table after the roles table', function (): void {
    expect(Schema::hasTable('access_center_roles'))->toBeTrue()
        ->and(Schema::getColumnListing('access_center_roles'))->toEqualCanonicalizing(['role_id', 'label', 'description', 'color', 'icon', 'created_at', 'updated_at']);
});

it('stores, updates and forgets role details', function (): void {
    $store = AccessCenter::roleDetailsStore();
    $editor = Role::findOrCreate('editor', 'web');
    $writer = Role::findOrCreate('writer', 'web');

    $store->put([
        $editor->id => new RoleDetails('Editor', 'Edits and publishes posts.', '#2563eb', 'pencil-square'),
        $writer->id => new RoleDetails(color: '#059669'),
    ]);

    expect($store)->toBeInstanceOf(DatabaseRoleDetailsStore::class)
        ->and($store->get([$editor->id, $writer->id, 999]))->toEqual([
            $editor->id => new RoleDetails('Editor', 'Edits and publishes posts.', '#2563eb', 'pencil-square'),
            $writer->id => new RoleDetails(color: '#059669'),
        ]);

    $store->put([$editor->id => $store->get([$editor->id])[$editor->id]->with(['color' => null, 'label' => 'Chief editor'])]);
    expect($store->get([$editor->id])[$editor->id])->toEqual(new RoleDetails('Chief editor', 'Edits and publishes posts.', null, 'pencil-square'));

    $store->put([$writer->id => new RoleDetails]);
    expect($store->get([$writer->id]))->toBe([]);

    $store->forget([$editor->id]);
    expect($store->get([$editor->id]))->toBe([])
        ->and($store->get([]))->toBe([]);
});

it('removes details together with the role', function (): void {
    $role = Role::findOrCreate('temporary', 'web');
    AccessCenter::roleDetailsStore()->put([$role->id => new RoleDetails('Temporary')]);

    $role->delete();

    expect(AccessCenter::roleDetailsStore()->get([$role->id]))->toBe([]);
});

it('uses a configured table name', function (): void {
    Schema::create('custom_role_details', function ($table): void {
        $table->unsignedBigInteger('role_id')->primary();
        $table->string('label')->nullable();
        $table->text('description')->nullable();
        $table->string('color')->nullable();
        $table->string('icon')->nullable();
        $table->timestamps();
    });
    config(['access-center.role_details.table' => 'custom_role_details']);

    AccessCenter::roleDetailsStore()->put([7 => new RoleDetails('Seven')]);

    expect(DB::table('custom_role_details')->value('label'))->toBe('Seven')
        ->and(DB::table('access_center_roles')->count())->toBe(0);
});

it('accepts a store class or instance', function (): void {
    $store = new class implements RoleDetailsStore
    {
        public function get(array $roleIds): array
        {
            return [1 => new RoleDetails('From memory')];
        }

        public function put(array $details): void {}

        public function forget(array $roleIds): void {}
    };

    AccessCenter::roleDetails($store);

    expect(AccessCenter::roleDetailsStore()->get([1])[1]->label)->toBe('From memory');
});

it('builds details from loose arrays', function (): void {
    expect(RoleDetails::fromArray(['label' => '', 'description' => 5, 'color' => '#000000', 'icon' => null])->toArray())
        ->toBe(['label' => null, 'description' => null, 'color' => '#000000', 'icon' => null])
        ->and((new RoleDetails)->isEmpty())->toBeTrue();
});

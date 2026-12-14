<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private Client $ownClient;
    private Client $otherClient;
    private Project $ownProject;
    private Project $otherProject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);

        $this->ownClient = Client::create(['name' => 'Own Client']);
        $this->otherClient = Client::create(['name' => 'Other Client']);
        $this->ownProject = Project::create(['name' => 'Own', 'client_id' => $this->ownClient->id, 'status' => 'live']);
        $this->otherProject = Project::create(['name' => 'Other', 'client_id' => $this->otherClient->id, 'status' => 'live']);
    }

    private function makeUser(string $role, ?int $clientId = null): User
    {
        $user = User::factory()->create(['role' => $role, 'client_id' => $clientId]);
        $user->assignRole($role);

        return $user;
    }

    public function test_client_cannot_use_ssh_tools(): void
    {
        $client = $this->makeUser('client', $this->ownClient->id);

        // Even on their own project: terminal, file manager, logs and vault import are admin tools.
        $this->actingAs($client)
            ->postJson(route('projects.terminal.execute', $this->ownProject), ['command' => 'id'])
            ->assertForbidden();
        $this->actingAs($client)
            ->postJson(route('projects.terminal.autocomplete', $this->ownProject), ['input' => 'l'])
            ->assertForbidden();
        $this->actingAs($client)
            ->getJson(route('projects.files.index', $this->ownProject))
            ->assertForbidden();
        $this->actingAs($client)
            ->getJson(route('projects.files.show', $this->ownProject))
            ->assertForbidden();
        $this->actingAs($client)
            ->postJson(route('projects.files.update', $this->ownProject), ['path' => '/tmp/x', 'content' => 'x'])
            ->assertForbidden();
        $this->actingAs($client)
            ->get(route('projects.logs.stream', $this->ownProject))
            ->assertForbidden();
    }

    public function test_manager_cannot_use_ssh_tools(): void
    {
        $manager = $this->makeUser('manager');

        $this->actingAs($manager)
            ->postJson(route('projects.terminal.execute', $this->ownProject), ['command' => 'id'])
            ->assertForbidden();
    }

    public function test_client_cannot_manage_plugins_or_view_admin_pages(): void
    {
        $client = $this->makeUser('client', $this->ownClient->id);

        foreach (['plugins.index', 'plugins.create', 'logs.index', 'server-status.index', 'telegram.index', 'reports.index'] as $name) {
            $this->actingAs($client)->get(route($name))->assertForbidden();
        }

        $this->actingAs($client)->post(route('plugins.processQueue'))->assertForbidden();
    }

    public function test_manager_can_view_plugins_but_not_change_them(): void
    {
        $manager = $this->makeUser('manager');

        $this->actingAs($manager)->get(route('plugins.index'))->assertOk();
        $this->actingAs($manager)->get(route('plugins.create'))->assertForbidden();
        $this->actingAs($manager)->post(route('plugins.processQueue'))->assertForbidden();
    }

    public function test_client_cannot_share_secret_of_another_clients_project(): void
    {
        $client = $this->makeUser('client', $this->ownClient->id);

        $payload = ['value' => 'secret', 'allowed_views' => 1];

        $this->actingAs($client)
            ->postJson(route('vault-shares.store'), $payload + ['project_id' => $this->otherProject->id])
            ->assertForbidden();

        $this->actingAs($client)
            ->postJson(route('vault-shares.store'), $payload + ['project_id' => $this->ownProject->id])
            ->assertOk();
    }

    public function test_client_cannot_open_another_clients_kanban(): void
    {
        $client = $this->makeUser('client', $this->ownClient->id);

        $this->actingAs($client)->get(route('clients.kanban', $this->otherClient))->assertForbidden();
    }

    public function test_client_search_only_returns_own_projects(): void
    {
        $client = $this->makeUser('client', $this->ownClient->id);
        Project::create(['name' => 'Shared name', 'client_id' => $this->ownClient->id, 'status' => 'live']);
        Project::create(['name' => 'Shared name too', 'client_id' => $this->otherClient->id, 'status' => 'live']);

        $response = $this->actingAs($client)->getJson(route('search', ['query' => 'Shared']))->assertOk();

        $this->assertCount(1, $response->json('projects'));
        $this->assertSame($this->ownClient->id, $response->json('projects.0.client_id'));
        $this->assertSame([], $response->json('clients'));
    }
}

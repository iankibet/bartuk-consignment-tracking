<?php

namespace App\Streams\Admin;

use App\Models\Client;
use Iankibet\Shbackend\App\Repositories\ShRepository;
use Iankibet\Streamline\Attributes\Permission;
use Iankibet\Streamline\Stream;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Clients (importers). Admins and agent staff manage them; deleting is
 * admin-only and refused while the client still has logins.
 */
#[Permission('clients')]
class ClientsStream extends Stream
{
    #[Permission('clients.list')]
    public function list(): Response
    {
        return Client::query()
            ->visibleTo(auth()->user())
            // select() before withCount(): a later select() would drop the count column
            ->select(['id', 'name', 'kra_pin', 'contact_name', 'phone', 'email', 'address', 'report_emails', 'is_active', 'created_at'])
            ->withCount('users')
            ->tableResponse(['name', 'kra_pin', 'contact_name', 'phone', 'email']);
    }

    /**
     * Active clients for pickers (e.g. the Users form).
     *
     * @return array{status: string, data: array<int, array{id: int, name: string}>}
     */
    #[Permission('clients.list')]
    public function options(): array
    {
        return [
            'status' => 'success',
            'data' => Client::query()
                ->visibleTo(auth()->user())
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name'])
                ->all(),
        ];
    }

    /** @return array{status: string, client: Client} */
    #[Permission('clients.create')]
    public function create(): array
    {
        return $this->persist(new Client);
    }

    /** @return array{status: string, client: Client} */
    #[Permission('clients.update')]
    public function update(?int $id = null): array
    {
        $id ??= request()->integer('id');

        return $this->persist(Client::query()->findOrFail($id));
    }

    /** @return array{status: string, message: string} */
    #[Permission('clients.delete')]
    public function destroy(?int $id = null): array
    {
        $id ??= request()->integer('id');
        $client = Client::query()->withCount('users')->findOrFail($id);

        abort_if($client->users_count > 0, 422, 'Remove or move this client\'s users first.');

        $client->delete();
        ShRepository::storeLog('client_deleted', "Deleted client {$client->name}", $client);

        return ['status' => 'success', 'message' => 'Client deleted'];
    }

    /** @return array{status: string, client: Client} */
    private function persist(Client $client): array
    {
        $data = Validator::validate(request()->all(), [
            'name' => ['required', 'string', 'max:255', Rule::unique('clients', 'name')->ignore($client->id)],
            'kra_pin' => ['nullable', 'string', 'max:20', Rule::unique('clients', 'kra_pin')->ignore($client->id)],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'report_emails' => ['nullable', 'array', 'max:20'],
            'report_emails.*' => ['email', 'max:255'],
            'is_active' => ['boolean'],
        ]);

        $client->fill($data)->save();
        $created = $client->wasRecentlyCreated;
        ShRepository::storeLog(
            $created ? 'client_created' : 'client_updated',
            ($created ? 'Created' : 'Updated')." client {$client->name}",
            $client,
        );

        return ['status' => 'success', 'client' => $client->fresh()];
    }
}

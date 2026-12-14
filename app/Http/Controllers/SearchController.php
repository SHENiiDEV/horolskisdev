<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $query = $request->input('query');

        if (empty($query)) {
            return view('search.results', [
                'query' => $query,
                'tasks' => [],
                'projects' => [],
                'clients' => [],
                'invoices' => [],
            ]);
        }

        $user = $request->user();
        $clientId = $user->isClient() ? $user->client_id : null;
        $like = "%{$query}%";

        $tasks = Task::where(function ($q) use ($like) {
                $q->where('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->when($user->isClient(), fn ($q) => $q->whereHas('project', fn ($p) => $p->where('client_id', $clientId)))
            ->limit(10)
            ->get();

        $projects = Project::where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('domain', 'like', $like);
            })
            ->when($user->isClient(), fn ($q) => $q->where('client_id', $clientId))
            ->limit(10)
            ->get();

        // Client users never see the client list
        $clients = $user->isClient()
            ? collect()
            : Client::where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->limit(10)
                ->get();

        $invoices = Invoice::where(function ($q) use ($like) {
                $q->where('public_id', 'like', $like)
                    ->orWhere('id', 'like', $like)
                    ->orWhere('notes', 'like', $like)
                    ->orWhere('status', 'like', $like);
            })
            ->when($user->isClient(), fn ($q) => $q->where('client_id', $clientId))
            ->limit(10)
            ->get();

        if ($request->wantsJson()) {
            return response()->json([
                'tasks' => $tasks,
                'projects' => $projects,
                'clients' => $clients,
                'invoices' => $invoices,
            ]);
        }

        return view('search.results', compact('tasks', 'projects', 'clients', 'invoices', 'query'));
    }
}

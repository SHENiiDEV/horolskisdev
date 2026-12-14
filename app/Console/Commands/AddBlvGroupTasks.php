<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AddBlvGroupTasks extends Command
{
    protected $signature = 'app:add-blvgroup-tasks
        {--client=2 : Client ID the project belongs to}
        {--user= : User ID the time entries are logged for (default: first admin)}
        {--date= : Day the work is logged on, Y-m-d (default: today)}';

    protected $description = 'Create the blvgroup.lv project with its completed SEO/tracking tasks (6 hours in total)';

    private const PROJECT_NAME = 'https://blvgroup.lv/';

    /**
     * Title, description and hours for each task. Hours add up to 6.
     */
    private const TASKS = [
        [
            'title' => 'Ссылки: конечные https-адреса LV/EN/RU',
            'description' => 'В меню, футерах, на главных и в хлебных крошках LV/EN/RU теперь стоят конечные https-адреса, без редиректов и 404. Слайдер новостей ведёт на свои новости, кнопка «назад» на проектах ведёт на проекты своего языка.',
            'hours' => 1.0,
        ],
        [
            'title' => 'Sitemap: очистка и отправка в GSC',
            'description' => 'Sitemap отправлен в GSC, статус Success. В нём остались только живые индексируемые страницы: служебное, тестовое, авторы, архивы и global sections убраны и закрыты noindex.',
            'hours' => 0.75,
        ],
        [
            'title' => 'hreflang: x-default на EN',
            'description' => 'x-default ведёт на EN, на архивах и служебных страницах его больше нет.',
            'hours' => 0.5,
        ],
        [
            'title' => 'Schema: Organization и WebSite',
            'description' => 'На всех страницах Organization с реквизитами, описание WebSite на языке страницы.',
            'hours' => 0.75,
        ],
        [
            'title' => 'H1: один H1 на каждой индексируемой странице',
            'description' => 'На всех 303 индексируемых страницах ровно один H1 (проекты, услуги, новости, списки новостей).',
            'hours' => 0.75,
        ],
        [
            'title' => 'Meta description для всех индексируемых страниц',
            'description' => 'Meta description есть у всех индексируемых страниц: дописали 47 страниц, 63 проекта, 2 новости и 3 категории на трёх языках.',
            'hours' => 1.25,
        ],
        [
            'title' => 'Трекинг: GTM, GA4, Ads, Meta Pixel, Clarity',
            'description' => 'Новый GTM с GA4, Ads-конверсиями, Meta Pixel и Clarity, тестовые заявки прошли.',
            'hours' => 0.75,
        ],
        [
            'title' => 'Видео на главной: постер и отложенная загрузка',
            'description' => 'Сначала постер, сам ролик подгружается после страницы.',
            'hours' => 0.25,
        ],
    ];

    public function handle(): int
    {
        $client = Client::find($this->option('client'));
        if (!$client) {
            $this->error("Client #{$this->option('client')} not found.");
            return self::FAILURE;
        }

        $user = $this->option('user')
            ? User::find($this->option('user'))
            : User::where('role', 'admin')->orderBy('id')->first();
        if (!$user) {
            $this->error('No user found for the time entries. Pass --user=ID.');
            return self::FAILURE;
        }

        $day = $this->option('date') ? Carbon::parse($this->option('date')) : now();
        $cursor = $day->copy()->setTime(9, 0);

        DB::transaction(function () use ($client, $user, &$cursor) {
            $project = Project::firstOrCreate(
                ['client_id' => $client->id, 'name' => self::PROJECT_NAME],
                ['domain' => 'https://blvgroup.lv', 'status' => 'live', 'pricing_type' => 'hourly']
            );
            $this->info(($project->wasRecentlyCreated ? 'Created' : 'Found') . " project #{$project->id} {$project->name} for client #{$client->id} {$client->name}");

            foreach (self::TASKS as $data) {
                $task = Task::firstOrCreate(
                    ['project_id' => $project->id, 'title' => $data['title']],
                    ['description' => $data['description'], 'estimated_hours' => $data['hours']]
                );
                $task->update(['status' => 'done']);

                $seconds = (int) round($data['hours'] * 3600);
                if (!$task->timeEntries()->exists()) {
                    TimeEntry::create([
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'task_id' => $task->id,
                        'start_time' => $cursor->copy(),
                        'end_time' => $cursor->copy()->addSeconds($seconds),
                        'duration' => $seconds,
                        'description' => $data['title'],
                    ]);
                    $cursor->addSeconds($seconds);
                    $note = 'time logged';
                } else {
                    $note = 'time already logged, skipped';
                }

                $this->line(sprintf('  #%d  %-55s %.2f h  done  (%s)', $task->id, $data['title'], $data['hours'], $note));
            }

            $total = TimeEntry::whereIn('task_id', $project->tasks()->pluck('id'))->sum('duration') / 3600;
            $this->info(sprintf('Total logged on project tasks: %.2f h', $total));
        });

        return self::SUCCESS;
    }
}

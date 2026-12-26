<?php

namespace App\Http\Controllers\Platform;

use App\Http\Controllers\Controller;
use App\Jobs\MakeSiteBackup;
use App\Models\PlatformAuditLog;
use App\Services\BackupPlace;
use App\Services\ServerCheck;
use App\Services\ServerErrors;
use App\Services\ServerWatch;
use App\Services\SiteBackup;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/** What the server still needs before real people use it. Only for the owner. */
class ServerController extends Controller
{
    /** The page shows the newest ones; `php artisan backup:bring-back` lists all. */
    private const SHOWN = 7;

    /** Kinds of errors on the page. */
    private const ERRORS = 10;

    public function index(Request $request, ServerCheck $checks, SiteBackup $backups, ServerErrors $errors): Response
    {
        return Inertia::render('platform/server', [
            'items' => fn (): array => $checks->all($request),
            // Then the list is a preview of what a public server would need.
            'rehearsal' => app()->environment('local'),
            // To whom a test email would go. Null: no email leaves this server.
            'testEmail' => $checks->emailsLeave() ? $request->user()?->email : null,
            // Not "errors": that is where every page gets what was wrong with a form.
            'failures' => fn (): array => array_map(fn (array $kind): array => [
                ...$kind,
                'first' => $this->date($kind['first']),
                'last' => $this->date($kind['last']),
            ], array_slice($errors->lately(), 0, self::ERRORS)),
            'backups' => fn (): array => [
                'possible' => $checks->worksInBackground(),
                'running' => Cache::has(MakeSiteBackup::ASKED) || $backups->busy(),
                'second' => config('backup.second_place') !== null,
                'days' => (int) config('backup.keep_days'),
                'weeks' => (int) config('backup.keep_weeks'),
                'list' => $this->backups($backups->place()),
            ],
        ]);
    }

    /** Asks for a backup now, for example before an update of the software. */
    public function backup(Request $request, ServerCheck $checks): RedirectResponse
    {
        if (! $checks->worksInBackground()) {
            throw ValidationException::withMessages(['message' => __('No work is done in the background on this server, so nothing would happen. Run :command on the server.', ['command' => 'php artisan backup:run'])]);
        }
        if (Cache::add(MakeSiteBackup::ASKED, true, 1800)) {
            PlatformAuditLog::record($request->user(), 'backup_asked');
            MakeSiteBackup::dispatch();
        }

        return back()->with('success', __('A backup is being made. It appears in the list when it is ready.'));
    }

    /** An email like the one that comes when something breaks. Only to the one who asks. */
    public function email(Request $request, ServerCheck $checks, ServerWatch $watch): RedirectResponse
    {
        $user = $request->user();
        abort_if($user === null, 403);
        if (! $checks->emailsLeave()) {
            throw ValidationException::withMessages(['message' => __('No email leaves this server, so nobody can get a new password. Fill in the :setting settings.', ['setting' => 'MAIL_'])]);
        }
        try {
            $watch->try($user);
        } catch (Throwable $exception) {
            report($exception);
            throw ValidationException::withMessages(['message' => __('The email could not be sent. The cause is in the log of the server.')]);
        }

        return back()->with('success', __('Sent to :email. Look whether it arrives, also among the unwanted emails.', ['email' => $user->email]));
    }

    private function date(int $moment): string
    {
        return CarbonImmutable::createFromTimestamp($moment, OverviewController::TIMEZONE)->toIso8601String();
    }

    /** @return list<array{name: string, date: string, database: int, files: int, bytes: int, copied: bool, tried: bool|null}> */
    private function backups(BackupPlace $place): array
    {
        $shown = [];
        foreach (array_slice($place->names(), 0, self::SHOWN) as $name) {
            try {
                [$list, $notes] = [$place->contents($name), $place->notes($name)];
            } catch (Throwable $exception) {
                // The check above the list says that something is wrong.
                report($exception);

                continue;
            }
            $shown[] = [
                'name' => $name,
                'date' => CarbonImmutable::parse($list['made_at'])->setTimezone(OverviewController::TIMEZONE)->toIso8601String(),
                'database' => array_sum(array_column($list['databases'], 'bytes')),
                'files' => $list['files']['count'],
                'bytes' => $list['files']['bytes'],
                'copied' => isset($notes['copied_at']),
                'tried' => $notes['tried_well'] ?? null,
            ];
        }

        return $shown;
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\MadrasaStorage;
use App\Support\Homepage\PublicTenant;
use App\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Counts every file that is sent to a madrasa, and refuses it when the room in its plan is used up.
 * It covers every page, so a new form with a file is limited without doing anything. Only new files
 * are refused; everything else keeps working.
 */
class EnsureStorageRoom
{
    /** These do not go into the folder of the open madrasa, or are only read and not kept. */
    private const NOT_ITS_FILES = [
        'platform.*', 'madrasa-application.*', 'tenants.store', 'admin.plan.pay',
        'profile.*', 'student.profile.*', 'admin.wifaq.import',
    ];

    /** Families cannot do anything about a full plan, so their applications always arrive. They do count. */
    private const FAMILIES = ['madrasa.apply.*', 'madrasa-site.apply.*'];

    public function __construct(private readonly TenantContext $context, private readonly MadrasaStorage $storage) {}

    public function handle(Request $request, Closure $next): Response
    {
        $files = Arr::where(Arr::dot($request->allFiles()), fn (mixed $file): bool => $file instanceof UploadedFile && $file->isValid());

        if ($files === [] || $request->routeIs(...self::NOT_ITS_FILES)) {
            return $next($request);
        }

        $bytes = (int) array_sum(array_map(fn (UploadedFile $file): int => (int) $file->getSize(), $files));

        if ($request->routeIs(...self::FAMILIES)) {
            $response = $next($request);
            // Known only now: the address names the madrasa.
            $madrasa = PublicTenant::find();
            if ($this->counts($madrasa) && ! $this->failed($response)) {
                $this->storage->add($madrasa, $bytes);
            }

            return $response;
        }

        $madrasa = $this->context->current();
        if (! $this->counts($madrasa)) {
            return $next($request);
        }

        if (! $this->storage->take($madrasa, $bytes)) {
            // At the field of the file, where a file that is too big is refused as well.
            throw ValidationException::withMessages(array_fill_keys(array_keys($files), $this->message($madrasa)));
        }

        $response = $next($request);
        if ($this->failed($response)) {
            $this->storage->giveBack($madrasa, $bytes);
        }

        return $response;
    }

    /**
     * Without the new column, on a server whose database is not updated yet, there is nothing to count with.
     *
     * @phpstan-assert-if-true Tenant $madrasa
     */
    private function counts(?Tenant $madrasa): bool
    {
        return $madrasa !== null && array_key_exists('storage_bytes', $madrasa->getAttributes());
    }

    private function message(Tenant $madrasa): string
    {
        // What the plan of the madrasa allows is nothing for its students and parents.
        if (in_array($madrasa->pivot->role, [Tenant::ROLE_STUDENT, Tenant::ROLE_PARENT], true)) {
            return __('The madrasa has no room for new files at the moment. Please tell its office.');
        }

        return __('There is no room for this file. The files of this madrasa take :used of :limit GB. Delete files that are not needed, or the owner can ask the software office for more.', [
            'used' => MadrasaStorage::gigabytes($this->storage->used($madrasa)),
            'limit' => MadrasaStorage::gigabytes((int) $this->storage->limit($madrasa)),
        ]);
    }

    /** Refused by the form or by an error, so nothing was saved. */
    private function failed(Response $response): bool
    {
        return ($response->exception ?? null) !== null;
    }
}

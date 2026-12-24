<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\WorksWithMoney;
use App\Http\Controllers\Controller;
use App\Models\PaymentAccount;
use App\Models\User;
use App\Services\Finance\FinanceAudit;
use App\Support\BankNumber;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * The accounts printed on fee challans. Whoever changes one decides where
 * parents' money goes, so only the owner or an admin may, with their password
 * again, and every change is recorded. Old QR images are kept for that record.
 */
class PaymentAccountController extends Controller
{
    use WorksWithMoney;

    private const QR_MAX_WIDTH = 800;

    public function __construct(private readonly FinanceAudit $audit) {}

    public function store(Request $request): RedirectResponse
    {
        $user = $this->editor($request);
        $tenantId = (int) $this->tenant()->id;
        $request->merge([
            'account_number' => BankNumber::clean($request->input('account_number')),
            'iban' => BankNumber::iban($request->input('iban')),
            'raast_id' => BankNumber::clean($request->input('raast_id')),
        ]);

        $data = $request->validate([
            'password' => ['required', 'string', 'current_password'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('tenant_id', $tenantId)],
            'bank_name' => ['nullable', 'string', 'max:100', 'required_with:account_number,iban'],
            'account_title' => ['required', 'string', 'max:100'],
            'account_number' => ['nullable', 'string', 'max:40', 'regex:/^[0-9][0-9 \-]{4,39}$/'],
            'iban' => ['nullable', 'string', 'max:34', function (string $attribute, mixed $value, Closure $fail): void {
                if (! BankNumber::validIban((string) $value)) {
                    $fail(__('This IBAN is not right. Check it against your bank statement.'));
                }
            }],
            // The mobile number a Raast ID is made from.
            'raast_id' => ['nullable', 'string', 'regex:/^\+?[0-9][0-9 \-]{8,19}$/'],
            'qr' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=150,min_height=150,max_width=4000,max_height=4000'],
            'remove_qr' => ['boolean'],
        ]);
        $branchId = isset($data['branch_id']) ? (int) $data['branch_id'] : null;
        $upload = $request->file('qr');

        DB::transaction(function () use ($data, $branchId, $upload, $tenantId, $user): void {
            $account = PaymentAccount::query()->where('branch_key', (int) $branchId)->lockForUpdate()->first();
            $before = $account?->snapshot();
            $qr = ($data['remove_qr'] ?? false) ? null : $account?->qr_path;

            if ($upload === null && $qr === null && ($data['account_number'] ?? null) === null
                && ($data['iban'] ?? null) === null && ($data['raast_id'] ?? null) === null) {
                throw ValidationException::withMessages(['account_number' => __('Enter an account number, an IBAN or a Raast ID, or upload the QR image.')]);
            }

            $account ??= new PaymentAccount(['branch_id' => $branchId, 'branch_key' => (int) $branchId]);
            $account->fill([
                'bank_name' => $data['bank_name'] ?? null,
                'account_title' => $data['account_title'],
                'account_number' => $data['account_number'] ?? null,
                'iban' => $data['iban'] ?? null,
                'raast_id' => $data['raast_id'] ?? null,
                'qr_path' => $upload instanceof UploadedFile ? $this->storeQr($upload, $tenantId) : $qr,
                'updated_by_name' => $user->name,
            ])->save();

            $this->audit->record('payment_account.saved', $account, $user, null, ['before' => $before, 'after' => $account->snapshot()], $branchId);
        });

        return back()->with('success', __('Payment details saved. Check a printed challan before giving it to parents.'));
    }

    public function destroy(Request $request, PaymentAccount $account): RedirectResponse
    {
        $user = $this->editor($request);
        $request->validate(['password' => ['required', 'string', 'current_password']]);

        DB::transaction(function () use ($account, $user): void {
            $this->audit->record('payment_account.removed', $account, $user, null, ['before' => $account->snapshot()], $account->branch_id);
            $account->delete();
        });

        return back()->with('success', __('Payment details removed.'));
    }

    private function editor(Request $request): User
    {
        $user = $this->user($request);
        abort_unless($user->isMadrasaAdmin(), 403);

        return $user;
    }

    /**
     * Saved again as a new PNG, which drops a phone photo's location and anything
     * else carried in the file. PNG keeps the edges of the code sharp.
     */
    private function storeQr(UploadedFile $file, int $tenantId): string
    {
        $directory = "tenants/{$tenantId}/payment";

        if (! function_exists('imagepng')) {
            $path = $file->store($directory, 'public');
            if (! is_string($path)) {
                throw new RuntimeException('The QR image could not be stored.');
            }

            return $path;
        }

        $image = @imagecreatefromstring((string) $file->get());
        if ($image === false) {
            throw ValidationException::withMessages(['qr' => __('This image could not be read. Try a PNG or JPG.')]);
        }
        if (imagesx($image) > self::QR_MAX_WIDTH) {
            $image = imagescale($image, self::QR_MAX_WIDTH) ?: $image;
        }
        ob_start();
        imagepng($image);
        $path = $directory.'/'.Str::uuid().'.png';

        if (! Storage::disk('public')->put($path, (string) ob_get_clean())) {
            throw new RuntimeException('The QR image could not be stored.');
        }

        return $path;
    }
}

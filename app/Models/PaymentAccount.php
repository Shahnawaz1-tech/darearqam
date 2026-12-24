<?php

namespace App\Models;

use App\Support\Homepage\PublicImage;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An account parents pay fees into. The row with no branch is the madrasa's; a
 * branch with its own row uses that instead. The two are never mixed, so one
 * account's number is never printed beside another's QR.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $branch_id
 * @property int $branch_key
 * @property string|null $bank_name
 * @property string $account_title
 * @property string|null $account_number
 * @property string|null $iban
 * @property string|null $raast_id
 * @property string|null $qr_path
 * @property string|null $updated_by_name
 * @property Carbon|null $updated_at
 * @property-read Branch|null $branch
 */
class PaymentAccount extends TenantOwnedModel
{
    protected $fillable = [
        'branch_id', 'branch_key', 'bank_name', 'account_title', 'account_number',
        'iban', 'raast_id', 'qr_path', 'updated_by_name',
    ];

    protected $attributes = ['branch_key' => 0];

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return Collection<int, self> by branch, the madrasa's under 0 */
    public static function byBranch(): Collection
    {
        return self::query()->get()->keyBy('branch_key');
    }

    /**
     * What a family is shown, only while something is owed so that nobody pays
     * twice. It follows the newest unpaid bill, like the printed challan.
     *
     * @return array{bankName: string|null, title: string, accountNumber: string|null, iban: string|null, raastId: string|null, qrUrl: string|null}|null
     */
    public static function forOwing(int $studentId): ?array
    {
        $bill = StudentFeeInvoice::query()->owing()->where('student_id', $studentId)->latest('id')->first();
        if ($bill === null) {
            return null;
        }
        $accounts = self::byBranch();

        return ($accounts->get((int) $bill->branch_id) ?? $accounts->get(0))?->forPayer();
    }

    /** @return array{bankName: string|null, title: string, accountNumber: string|null, iban: string|null, raastId: string|null, qrUrl: string|null} */
    public function forPayer(): array
    {
        return [
            'bankName' => $this->bank_name,
            'title' => $this->account_title,
            'accountNumber' => $this->account_number,
            'iban' => $this->iban,
            'raastId' => $this->raast_id,
            'qrUrl' => PublicImage::url($this->qr_path),
        ];
    }

    /** @return array<string, mixed> what the history of changes keeps */
    public function snapshot(): array
    {
        return $this->only(['bank_name', 'account_title', 'account_number', 'iban', 'raast_id', 'qr_path']);
    }
}

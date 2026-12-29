<?php

namespace App\Services\Cash;

use App\Models\Cashbox;
use App\Models\Payment;
use App\Models\Shift;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\CurrentStore;
use App\Support\ApiException;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function __construct(
        private CurrentStore $currentStore,
        private AuditLogger $audit,
    ) {}

    public function open(array $data): Shift
    {
        return DB::transaction(function () use ($data) {
            $cashbox = Cashbox::query()->whereKey($data['cashbox_id'])->lockForUpdate()->firstOrFail();
            if ($cashbox->kind !== 'cash') {
                throw new ApiException('Only cash cashboxes use shifts.', 'shift_cashbox_required');
            }

            $existing = Shift::query()->where('cashbox_id', $cashbox->id)->where('status', 'open')->lockForUpdate()->first();
            if ($existing) {
                throw new ApiException('This cashbox already has an open shift.', 'shift_already_open');
            }

            $shift = Shift::query()->create([
                'cashbox_id' => $cashbox->id,
                'opened_by' => Auth::id(),
                'opened_at' => now(),
                'opening_cash' => Money::of($data['opening_cash'] ?? 0),
                'status' => 'open',
                'is_locked' => false,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->audit->record('shift.opened', $shift, null, $shift->toArray());

            return $shift;
        });
    }

    public function close(Shift $shift, array $data): Shift
    {
        return DB::transaction(function () use ($shift, $data) {
            $shift = Shift::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($shift->status !== 'open') {
                throw new ApiException('Shift is already closed.', 'shift_closed');
            }

            $cashIn = Payment::query()->where('shift_id', $shift->id)->where('direction', 'in')->where('method', 'cash')->sum('amount');
            $cashOut = Payment::query()->where('shift_id', $shift->id)->where('direction', 'out')->where('method', 'cash')->sum('amount');
            $expected = Money::add($shift->opening_cash, Money::sub($cashIn, $cashOut));
            $counted = Money::of($data['actual_counted_cash']);

            $before = $shift->toArray();
            $shift->fill([
                'closed_by' => Auth::id(),
                'closed_at' => now(),
                'expected_cash' => $expected,
                'actual_counted_cash' => $counted,
                'variance' => Money::sub($counted, $expected),
                'status' => 'closed',
                'is_locked' => true,
                'notes' => $data['notes'] ?? $shift->notes,
            ])->save();

            $this->audit->record('shift.closed', $shift, $before, $shift->fresh()->toArray());

            return $shift->fresh();
        });
    }

    public function requireOpenCashShift(int $cashboxId): Shift
    {
        $shift = Shift::query()
            ->where('cashbox_id', $cashboxId)
            ->where('status', 'open')
            ->lockForUpdate()
            ->first();

        if (! $shift) {
            throw new ApiException('Cash movements require an open shift.', 'shift_required');
        }

        return $shift;
    }
}

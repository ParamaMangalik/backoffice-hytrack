<?php

namespace App\Http\Middleware;

use App\Enums\InvitationStatus;
use App\Enums\UserRole;
use App\Models\CompanionShare;
use App\Models\Patient;
use App\Models\User;
use App\Support\HospitalTime;
use App\Support\VisitView;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $patient = $user?->role === UserRole::Patient ? $user->patient : null;

        return [
            ...parent::share($request),
            'hospital' => config('hytrack.hospital'),
            'demo' => config('hytrack.demo_controls'),
            'pollSeconds' => config('hytrack.poll_seconds'),
            'today' => HospitalTime::dateLabel(HospitalTime::today()),
            'now' => HospitalTime::clock(now()),
            // Jam server saat respons ini dibuat: ditampilkan sebagai "sinkron terakhir" di layar live.
            'syncedAt' => HospitalTime::now()->format('H.i.s'),
            'auth' => $user ? $this->account($user) : null,
            // Kerangka aplikasi pasien, Beranda, Hya, dan layar kunjungan semuanya membaca kunjungan saat ini.
            'visit' => fn () => VisitView::forPatient($patient?->currentVisit()),
            'unread' => fn () => $patient?->notifications()->whereNull('read_at')->count() ?? 0,
            // Panggilan terbaru: halaman pasien membunyikan suara, getar, dan notifikasi sistem.
            'callAlert' => fn () => $patient ? $this->callAlert($patient) : null,
            'following' => fn () => $patient ? CompanionShare::live()->where('status', InvitationStatus::Accepted)
                ->where('companion_user_id', $user->user_id)->count() : 0,
        ];
    }

    /** Notifikasi yang berarti pasien dipanggil atau giliran sudah dekat. */
    public const CALL_TRIGGERS = ['up_next', 'called', 'recalled', 'medicine_called'];

    /**
     * Panggilan terakhir dalam 10 menit terakhir, atau null. "age" (detik) membuat halaman yang baru
     * dibuka tidak membunyikan panggilan yang sudah lama.
     *
     * @return array{id: int, trigger: string, message: string, action: ?string, age: int}|null
     */
    private function callAlert(Patient $patient): ?array
    {
        $call = $patient->notifications()
            ->whereIn('trigger_type', self::CALL_TRIGGERS)
            ->where('sent_at', '>=', now()->subMinutes(10))
            ->orderByDesc('notification_id')
            ->first();

        return $call ? [
            'id' => $call->notification_id,
            'trigger' => $call->trigger_type,
            'message' => $call->message_body,
            'action' => $call->action_instruction,
            'age' => (int) $call->sent_at->diffInSeconds(now(), true),
        ] : null;
    }

    /** @return array<string, mixed> */
    private function account(User $user): array
    {
        $isPatient = $user->role === UserRole::Patient;
        $profile = $isPatient ? $user->patient : $user->staff;

        return [
            'role' => $user->role->value,
            'name' => $profile?->full_name ?? $user->username,
            'phone' => $isPatient ? $profile?->maskedPhone() : null,
            'unit' => $isPatient ? null : $profile?->work_unit,
        ];
    }
}

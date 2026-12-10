<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClassGroup;
use App\Models\ClassSession;
use App\Models\Holiday;
use App\Models\Payment;
use App\Models\Student;
use App\Models\Subscription;
use App\Services\Alerts;
use App\Services\Billing;
use App\Services\Finance;
use App\Services\Trends;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    public function index()
    {
        $month = [now()->startOfMonth(), now()->endOfMonth()];
        $today = today();

        return view('admin.dashboard', [
            'title' => 'Resumen',
            'kpi' => [
                'active' => Student::where('status', 'active')->count(),
                'trial' => Student::where('status', 'trial')->count(),
                'pending' => Student::where('status', 'pending_payment')->count(),
                'past_due' => Subscription::where('status', 'past_due')->count(),
                'income' => (int) Payment::where('status', 'paid')->whereBetween('paid_at', $month)->sum('amount_cents'),
                'expected' => (int) Subscription::where('status', 'active')->whereBetween('next_charge_on', [$today->copy()->startOfMonth(), $today->copy()->addMonth()->endOfMonth()])->sum('amount_cents'),
            ],
            'trialsToAssign' => Student::where('status', 'trial')->whereNull('trial_session_id')->with('guardian')->oldest()->get(),
            'trialsDone' => Student::where('status', 'trial')->whereNotNull('trial_session_id')
                ->whereHas('trialSession', fn ($q) => $q->whereDate('date', '<=', $today))->with('trialSession.group', 'level')->get(),
            'recentPayments' => Payment::with('user', 'items')->orderByRaw('COALESCE(paid_at, created_at) DESC')->limit(6)->get(),
            'recentStudents' => Student::with('guardian')->latest()->limit(5)->get(),
            'today' => ClassGroup::where('active', true)->where('weekday', $today->dayOfWeekIso)->with('level', 'monitor')->withCount('activeStudents')->orderBy('starts_at')->get(),
            'todaySessions' => ClassSession::whereDate('date', $today)->get()->keyBy('class_group_id'),
            'holiday' => Holiday::onDate($today),
            'nextBilling' => today()->day <= config('school.billing_day') ? today()->day(config('school.billing_day')) : today()->addMonthNoOverflow()->day(config('school.billing_day')),
            'stripe' => Billing::stripeConfigured(),
            'alerts' => Alerts::all(),
            'money' => Finance::month($shown = (preg_match('/^\d{4}-\d{2}$/', (string) request('mes')) ? Carbon::parse(request('mes').'-01') : today())),
            'shown' => $shown,
            'forecast' => Finance::forecastMonth(today()->addMonthNoOverflow()),
            'season' => Finance::season(),
            'trend' => Trends::joinsAndLeaves(), 'occupancy' => Trends::occupancy(),
        ]);
    }

    public function runBilling(Billing $billing)
    {
        [$ok, $ko] = $billing->runRenewals();

        return back()->with('ok', "Cobros ejecutados: $ok correctos, $ko fallidos.");
    }
}

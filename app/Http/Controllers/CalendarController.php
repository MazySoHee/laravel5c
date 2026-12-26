<?php

namespace App\Http\Controllers;

use App\Models\Debt;
use App\Models\RecurringTransaction;
use App\Models\Subscription;
use App\Models\Transaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Kalender keuangan: transaksi yang sudah terjadi + tagihan, transaksi berulang, dan utang yang akan datang */
class CalendarController extends Controller
{
    public function index(Request $request)
    {
        $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $month = $request->filled('month') ? Carbon::createFromFormat('!Y-m', $request->month) : today()->startOfMonth();
        $start = $month->copy()->startOfMonth();
        $end = $month->copy()->endOfMonth();

        // Total masuk/keluar per tanggal (dikelompokkan di PHP: SQLite tes menyimpan tanggal beserta jam)
        $days = [];
        Transaction::whereBetween('transaction_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])
            ->get(['transaction_date', 'type', 'amount'])
            ->each(function ($t) use (&$days) {
                $key = $t->transaction_date->toDateString();
                $days[$key][$t->type] = ($days[$key][$t->type] ?? 0) + (float) $t->amount;
            });

        $schedule = $this->schedule($start, $end);
        foreach ($schedule as $e) {
            $days[$e['date']->toDateString()]['scheduled'] = true;
        }

        // Tanggal terpilih: dari URL, hari ini bila di bulan ini, atau tanggal 1
        $selected = $request->filled('date') && Carbon::parse($request->date)->isSameMonth($month)
            ? Carbon::parse($request->date)
            : (today()->isSameMonth($month) ? today() : $start->copy());
        $dayTransactions = Transaction::with(['category', 'account'])
            ->whereBetween('transaction_date', [$selected->toDateString(), $selected->toDateString().' 23:59:59'])
            ->orderByDesc('id')->get();

        return view('calendar.index', [
            'month' => $month,
            'days' => $days,
            'schedule' => $schedule,
            'selected' => $selected,
            'daySchedule' => $schedule->filter(fn ($e) => $e['date']->isSameDay($selected))->values(),
            'dayTransactions' => $dayTransactions,
            'upcomingTotal' => $schedule->filter(fn ($e) => $e['date']->gte(today()) && $e['type'] === 'expense')->sum('amount'),
        ]);
    }

    /** Jadwal mendatang dalam rentang: tagihan langganan, transaksi berulang/cicilan, dan utang jatuh tempo */
    private function schedule(Carbon $start, Carbon $end)
    {
        $schedule = collect();
        foreach (Subscription::all() as $s) {
            foreach ($s->occurrencesIn($start, $end) as $d) {
                $schedule->push(['date' => $d, 'icon' => 'repeat', 'title' => $s->name, 'sub' => 'Tagihan langganan', 'type' => 'expense', 'amount' => (float) $s->amount, 'url' => route('subscriptions.index')]);
            }
        }
        foreach (RecurringTransaction::all() as $r) {
            foreach ($r->occurrencesIn($start, $end) as $d) {
                $schedule->push(['date' => $d, 'icon' => 'list', 'title' => $r->description ?: 'Transaksi berulang', 'sub' => $r->installments ? 'Cicilan' : 'Transaksi berulang', 'type' => $r->type, 'amount' => (float) $r->amount, 'url' => route('recurring.index')]);
            }
        }
        foreach (Debt::whereNull('paid_at')->whereBetween('due_date', [$start->toDateString(), $end->toDateString().' 23:59:59'])->get() as $debt) {
            $payable = $debt->type === 'payable';
            $schedule->push(['date' => $debt->due_date, 'icon' => 'landmark', 'title' => ($payable ? 'Bayar utang ke ' : 'Tagih piutang dari ').$debt->person,
                'sub' => 'Jatuh tempo'.($debt->isOverdue() ? ', terlewat' : ''), 'type' => $payable ? 'expense' : 'income', 'amount' => (float) $debt->amount, 'url' => route('debts.index')]);
        }

        return $schedule->sortBy(fn ($e) => $e['date']->timestamp)->values();
    }

    /** Ekspor jadwal 12 bulan ke depan sebagai berkas .ics untuk aplikasi kalender di HP */
    public function export()
    {
        $esc = fn ($t) => str_replace(['\\', ';', ',', "\n"], ['\\\\', '\\;', '\\,', '\\n'], $t);
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Sakuria//Jadwal Keuangan//ID', 'CALSCALE:GREGORIAN', 'X-WR-CALNAME:Sakuria'];
        foreach ($this->schedule(today(), today()->addYear()) as $e) {
            $sign = $e['type'] === 'income' ? '+' : '-';
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:'.md5($e['sub'].$e['title'].$e['date']->toDateString()).'@sakuria';
            $lines[] = 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z');
            $lines[] = 'DTSTART;VALUE=DATE:'.$e['date']->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$e['date']->copy()->addDay()->format('Ymd');
            // shortcut: baris >75 byte tidak dilipat (RFC 5545); Google/iPhone tetap membacanya, lipat bila ada aplikasi yang menolak
            $lines[] = 'SUMMARY:'.$esc($e['title'].' ('.$sign.'Rp '.number_format($e['amount'], 0, ',', '.').')');
            $lines[] = 'DESCRIPTION:'.$esc($e['sub'].' · Sakuria');
            // Pengingat sehari sebelumnya pukul 09.00
            $lines = array_merge($lines, ['BEGIN:VALARM', 'ACTION:DISPLAY', 'DESCRIPTION:'.$esc($e['title']), 'TRIGGER:-PT15H', 'END:VALARM', 'END:VEVENT']);
        }
        $lines[] = 'END:VCALENDAR';

        return response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="jadwal-sakuria.ics"',
            'Cache-Control' => 'no-store',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\Notice;
use App\Models\AuditLog;
use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Throwable;

class ConfigController extends Controller
{
    public function index(Request $request)
    {
        $tab = array_key_exists((string) $request->query('tab'), Settings::GROUPS) ? $request->query('tab') : 'negocio';

        return view('admin.config', ['title' => 'Configuración', 'tab' => $tab]);
    }

    public function save(Request $request, string $group)
    {
        abort_unless(array_key_exists($group, Settings::GROUPS), 404);
        $rules = [];
        foreach (Settings::FIELDS as $key => [$g, $label, , $type]) {
            if ($g !== $group) {
                continue;
            }
            $f = str_replace('.', '__', $key);
            $rules[$f] = match ($type) {
                'email' => 'nullable|email:filter|max:190',
                'url' => 'nullable|url|max:255',
                'int' => 'nullable|integer|min:0|max:1000',
                'money' => ['nullable', 'regex:/^\d+([.,]\d{1,2})?$/'],
                'password_hash' => 'nullable|string|min:6|max:100',
                default => 'nullable|string|max:2000',
            };
        }
        if ($group === 'escuela') {
            $rules['school__billing_day'] = 'required|integer|min:1|max:28';
        }
        if ($group === 'analitica') {
            $rules['analytics__gtm'] = ['nullable', 'regex:/^GTM-[A-Z0-9]{4,12}$/'];
            $rules['analytics__ga4'] = ['nullable', 'regex:/^G-[A-Z0-9]{4,14}$/'];
            $rules['analytics__meta_pixel'] = ['nullable', 'regex:/^\d{6,20}$/'];
        }
        if ($group === 'acceso') {
            $request->merge(['access__admins' => (string) $request->input('access__admins')]);
            $me = mb_strtolower(Auth::user()->email);
            $list = array_filter(array_map(fn ($e) => mb_strtolower(trim($e)), explode(',', (string) $request->input('access__admins'))));
            if (Auth::user()->role !== 'admin' && ! in_array($me, $list, true)) {
                return back()->withInput()->with('error', 'No puedes quitarte a ti mismo de administradores: te quedarías sin acceso.');
            }
        }
        $request->validate($rules, [
            'analytics__gtm.regex' => 'El ID de Tag Manager tiene la forma GTM-XXXXXXX.',
            'analytics__ga4.regex' => 'El ID de Google Analytics tiene la forma G-XXXXXXXXXX.',
            'analytics__meta_pixel.regex' => 'El ID del píxel de Meta es un número.',
        ]);
        $changed = array_values(array_filter(array_keys(Settings::FIELDS), fn ($k) => Settings::FIELDS[$k][0] === $group
            && ($request->filled(str_replace('.', '__', $k)) || $request->has(str_replace('.', '__', $k).'__clear'))));
        Settings::save($group, $request->all());
        Audit::log('settings.save', Settings::GROUPS[$group], implode(', ', array_map(fn ($k) => Settings::FIELDS[$k][1], $changed)));

        return redirect('/admin/configuracion?tab='.$group)->with('ok', 'Guardado.');
    }

    public function activity(Request $request)
    {
        $logs = AuditLog::with('user')->when($request->query('accion'), fn ($q, $v) => $q->where('action', $v))
            ->latest('id')->paginate(100)->withQueryString();

        return view('admin.activity', ['title' => 'Actividad', 'logs' => $logs]);
    }

    public function testMail(Request $request)
    {
        $to = Auth::user()->email;
        try {
            Mail::to($to)->send(new Notice('Email de prueba', ['Si lees esto, el correo de la escuela funciona.']));
        } catch (Throwable $e) {
            return redirect('/admin/configuracion?tab=correo')->with('error', 'No se ha podido enviar: '.$e->getMessage());
        }
        $note = config('mail.default') === 'log' ? ' El envío está en modo «log»: no sale de verdad, queda en el registro.' : '';

        return redirect('/admin/configuracion?tab=correo')->with('ok', 'Email de prueba enviado a '.$to.'.'.$note);
    }
}

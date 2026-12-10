<?php

namespace App\Http\Controllers;

use App\Models\Passkey;
use App\Services\LoginService;
use App\Services\Passkeys;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/** Acceso de cada usuario: passkeys, código por email y confirmación de identidad. */
class SecurityController extends Controller
{
    public function __construct(private Passkeys $passkeys, private LoginService $login) {}

    public function index(Request $request)
    {
        $user = $request->user();

        return view('account.security', [
            'title' => 'Mi cuenta', 'user' => $user, 'keys' => $user->passkeys()->get(),
            'layout' => $user->isAdmin() ? 'layouts.admin' : 'layouts.pwa',
        ]);
    }

    public function createOptions(Request $request)
    {
        return response()->json($this->passkeys->createOptions($request->user()));
    }

    /** El navegador avisa de por qué no ha podido crear o usar la passkey: queda en el log para poder diagnosticarlo. */
    public function clientError(Request $request)
    {
        Log::warning('passkey: fallo en el navegador', [
            'user' => $request->user()?->id, 'mode' => substr((string) $request->input('mode'), 0, 20),
            'name' => substr((string) $request->input('name'), 0, 60), 'message' => substr((string) $request->input('message'), 0, 300),
            'seconds' => (int) $request->input('seconds'), 'host' => $request->getHost(), 'ua' => substr((string) $request->userAgent(), 0, 200),
        ]);

        return response()->json(['ok' => true]);
    }

    public function store(Request $request)
    {
        $name = (string) $request->input('name', '');
        [$ok, $error] = $this->passkeys->register($request->user(), (array) $request->input('credential', []), $name);
        if (! $ok) {
            Log::warning('passkey: registro rechazado', ['user' => $request->user()->id, 'error' => $error, 'ua' => substr((string) $request->userAgent(), 0, 200)]);

            return response()->json(['error' => $error], 422);
        }
        Audit::log('passkey.add', $request->user()->email, $name);
        session()->flash('ok', 'Passkey guardada. La próxima vez podrás entrar con ella.');

        return response()->json(['ok' => true]);
    }

    public function destroy(Request $request, Passkey $passkey)
    {
        abort_unless($passkey->user_id === $request->user()->id, 404);
        $passkey->delete();
        Audit::log('passkey.remove', $request->user()->email, $passkey->name);

        return back()->with('ok', 'Passkey eliminada.');
    }

    /* ---------- Entrar con passkey ---------- */

    public function loginOptions()
    {
        return response()->json($this->passkeys->getOptions(null, 'login'));
    }

    public function loginVerify(Request $request)
    {
        $key = $this->passkeys->verify((array) $request->input('credential', []), 'login');
        if (! $key) {
            return response()->json(['error' => 'No hemos podido comprobar la passkey. Entra con el código por email.'], 422);
        }
        $this->login->login($key->user);
        session(['confirmed_at' => time()]);
        Audit::log('login.passkey', $key->user->email, $key->name, $key->user_id);

        return response()->json(['redirect' => $this->login->redirectAfterLogin()->getTargetUrl()]);
    }

    /* ---------- Confirmar identidad antes de una acción delicada ---------- */

    public function confirmForm(Request $request)
    {
        if ($request->filled('next')) {
            session(['confirm_next' => safe_next($request->query('next'), '/app')]);
        }

        return view('account.confirm', [
            'title' => 'Confirma que eres tú', 'user' => $request->user(),
            'hasPasskey' => $request->user()->passkeys()->exists(), 'codeSent' => (bool) session('confirm_code_sent'),
            'layout' => $request->user()->isAdmin() ? 'layouts.admin' : 'layouts.pwa',
        ]);
    }

    public function confirmSendCode(Request $request)
    {
        $again = (bool) session('confirm_code_sent');
        [$ok, $error] = $this->login->sendOtp($request->user()->email, $request->ip());
        if ($ok) {
            session(['confirm_code_sent' => true]);
        }
        $sent = $again
            ? 'Te hemos enviado un código nuevo a '.$request->user()->email.'. El anterior ya no vale.'
            : 'Te hemos enviado un código a '.$request->user()->email.'.';

        return redirect('/cuenta/confirmar')->with($ok ? 'ok' : 'error', $ok ? $sent : $error);
    }

    public function confirmCode(Request $request)
    {
        [$ok, $error] = $this->login->verifyOtp($request->user()->email, (string) $request->input('code'));
        if (! $ok) {
            return redirect('/cuenta/confirmar')->with('error', $error);
        }

        return $this->confirmed('código');
    }

    public function confirmOptions(Request $request)
    {
        return response()->json($this->passkeys->getOptions($request->user(), 'confirm'));
    }

    public function confirmPasskey(Request $request)
    {
        $key = $this->passkeys->verify((array) $request->input('credential', []), 'confirm', $request->user());
        if (! $key) {
            return response()->json(['error' => 'No hemos podido comprobar la passkey.'], 422);
        }

        return response()->json(['redirect' => $this->confirmed('passkey')->getTargetUrl()]);
    }

    /** Confirmado: de vuelta a donde se estaba, con lo que se había escrito en el formulario. */
    private function confirmed(string $how): RedirectResponse
    {
        session(['confirmed_at' => time()]);
        session()->forget('confirm_code_sent');
        Audit::log('confirm', Auth::user()->email, $how);

        $next = safe_next(session()->pull('confirm_next'), '/cuenta/seguridad');
        $input = session()->pull('confirm_input');
        $dropped = (bool) session()->pull('confirm_dropped');
        if (! is_array($input)) {
            return redirect($next)->with('ok', 'Identidad confirmada.');
        }

        return redirect($next)->withInput($input)->with('ok', 'Identidad confirmada. Aquí tienes lo que habías escrito: revísalo y pulsa de nuevo el botón para terminar.'
            .($dropped ? ' Las contraseñas y claves no se guardan por el camino: vuelve a escribirlas.' : ''));
    }
}

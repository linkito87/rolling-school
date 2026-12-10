<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Support\Audit;
use App\Support\Terms;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Condiciones de la escuela: verlas (marca que se han abierto) y aceptarlas. */
class TermsController extends Controller
{
    public function show()
    {
        Terms::markOpened();
        if ($t = Terms::current()) {
            return response()->file(Storage::path($t['path']), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="condiciones-rolling-school.pdf"',
                'Cache-Control' => 'no-store',
            ]);
        }
        abort_unless($url = config('school.business.terms_url'), 404);

        return redirect()->away($url);
    }

    /** Página de pago: la cuenta acepta antes de poder pagar. */
    public function acceptForPayment(Request $request, string $token)
    {
        $payment = Payment::where('token', $token)->with('user')->firstOrFail();
        $this->validated($request);
        Terms::accept($payment->user);

        return redirect('/pago/'.$token);
    }

    /** La página para aceptarlas es un paso de la bienvenida. */
    public function appForm()
    {
        return redirect('/app/bienvenida');
    }

    public function appAccept(Request $request)
    {
        $this->validated($request);
        Terms::accept($request->user());
        Audit::log('terms.accept', $request->user()->email, 'Versión '.(Terms::version() ?? 'web'));

        return redirect('/app/bienvenida')->with('ok', 'Gracias. Condiciones aceptadas.');
    }

    private function validated(Request $request): void
    {
        $request->validate(['terms' => 'accepted'], ['terms.accepted' => 'Marca la casilla para aceptar las condiciones.']);
        if (Terms::available() && ! Terms::wasOpened()) {
            back()->withErrors(['terms' => 'Abre y lee las condiciones antes de aceptarlas.'])->throwResponse();
        }
    }
}

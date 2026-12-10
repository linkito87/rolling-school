<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Models\ClassGroup;
use App\Models\Level;
use App\Models\MailLog;
use App\Models\Student;
use App\Services\Broadcaster;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Avisos: mensajes a varias familias (borrador → revisar → enviar) y el registro de todos los emails que salen. */
class BroadcastController extends Controller
{
    public function __construct(private Broadcaster $broadcaster) {}

    public function index(Request $request)
    {
        $tab = $request->query('tab') === 'emails' ? 'emails' : 'avisos';
        $q = trim((string) $request->query('q'));

        return view('admin.broadcasts.index', [
            'title' => 'Avisos', 'tab' => $tab, 'q' => $q,
            'broadcasts' => $tab === 'avisos' ? Broadcast::with('author')->latest('id')->paginate(30)->withQueryString() : null,
            'mails' => $tab === 'emails' ? MailLog::with('user')
                ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('email', 'like', '%'.$q.'%')->orWhere('subject', 'like', '%'.$q.'%')))
                ->latest('id')->paginate(50)->withQueryString() : null,
        ]);
    }

    public function create(Request $request)
    {
        $ids = array_map('intval', (array) $request->session()->get('aviso_ids', []));

        return view('admin.broadcasts.create', [
            'title' => 'Nuevo aviso', 'ids' => $ids,
            'picked' => $ids ? Student::whereKey($ids)->orderBy('first_name')->get() : collect(),
            'groups' => ClassGroup::where('active', true)->with('level')->withCount('activeStudents')->orderBy('weekday')->orderBy('starts_at')->get(),
            'levels' => Level::ordered(),
            'tags' => Student::whereNotNull('tags')->pluck('tags')->flatten()->unique()->sort()->values(),
        ]);
    }

    /** Guarda el borrador con sus destinatarios. No envía nada. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'to' => ['required', Rule::in(array_merge(array_keys(Broadcaster::AUDIENCES), ['alumnos']))],
            'group_id' => 'nullable|integer', 'modality' => 'nullable|string|max:16', 'level_id' => 'nullable|integer', 'tag' => 'nullable|string|max:60',
            'ids' => 'array', 'ids.*' => 'integer',
            'subject' => 'required|string|min:3|max:150', 'body' => 'required|string|min:10|max:5000',
        ], ['subject.required' => 'Escribe el asunto.', 'body.required' => 'Escribe el mensaje.', 'body.min' => 'El mensaje es demasiado corto.']);
        $value = match ($data['to']) {
            'clase' => $data['group_id'] ?? null, 'modalidad' => $data['modality'] ?? null,
            'nivel' => $data['level_id'] ?? null, 'etiqueta' => $data['tag'] ?? null, default => null,
        };
        if (in_array($data['to'], ['clase', 'modalidad', 'nivel', 'etiqueta'], true) && ! $value) {
            return back()->withInput()->with('error', 'Elige a quién va el aviso.');
        }
        [$users, $label] = $this->broadcaster->audience($data['to'], $value !== null ? (string) $value : null, $data['ids'] ?? []);
        if ($users->isEmpty()) {
            return back()->withInput()->with('error', 'No hay ninguna cuenta en ese grupo: no hay a quién enviarlo.');
        }
        $b = $this->broadcaster->draft('notice', $data['subject'], $data['body'], $users, $label, $request->user());
        $request->session()->forget('aviso_ids');

        return redirect('/admin/avisos/'.$b->id)->with('ok', 'Borrador guardado. Revísalo: todavía no se ha enviado nada.');
    }

    public function show(Broadcast $broadcast)
    {
        return view('admin.broadcasts.show', [
            'title' => $broadcast->subject, 'b' => $broadcast,
            'recipients' => $broadcast->recipients()->with('user.students')->get()->sortBy(fn ($r) => mb_strtolower($r->user?->displayName() ?? '')),
            'lines' => $this->broadcaster->previewLines($broadcast), 'cta' => $this->broadcaster->cta($broadcast),
        ]);
    }

    public function test(Request $request, Broadcast $broadcast)
    {
        $this->broadcaster->sendTest($broadcast, $request->user());

        return back()->with('ok', 'Te hemos enviado una copia a '.$request->user()->email.'. A las familias todavía no se les ha enviado nada.');
    }

    public function send(Request $request, Broadcast $broadcast)
    {
        abort_unless($broadcast->status === 'draft', 409);
        $this->broadcaster->start($broadcast, $request->user());

        return redirect('/admin/avisos/'.$broadcast->id)->with('ok', 'Enviando a '.$broadcast->total.' '.($broadcast->total === 1 ? 'cuenta' : 'cuentas').'. Puedes dejar esta página abierta para ver cómo va.');
    }

    /** Siguiente lote (lo llama la propia pantalla mientras está abierta). */
    public function batch(Broadcast $broadcast)
    {
        $this->broadcaster->sendBatch($broadcast);
        $broadcast->refresh();

        return response()->json(['status' => $broadcast->status, 'sent' => $broadcast->sent, 'failed' => $broadcast->failed, 'total' => $broadcast->total]);
    }

    public function retry(Broadcast $broadcast)
    {
        abort_unless($broadcast->status === 'done' && $broadcast->failed > 0, 409);
        $this->broadcaster->retryFailed($broadcast);

        return back()->with('ok', 'Volvemos a intentarlo con los que fallaron.');
    }

    /** Quita una cuenta del borrador. */
    public function dropRecipient(Broadcast $broadcast, int $recipient)
    {
        abort_unless($broadcast->status === 'draft', 409);
        $broadcast->recipients()->whereKey($recipient)->delete();
        $broadcast->update(['total' => $broadcast->recipients()->count()]);

        return back()->with('ok', 'Quitada de este aviso.');
    }

    public function destroy(Broadcast $broadcast)
    {
        abort_unless($broadcast->status === 'draft', 409);
        $broadcast->delete();
        Audit::log('broadcast.remove', $broadcast->subject, $broadcast->total.' cuentas');

        return redirect('/admin/avisos')->with('ok', 'Borrador descartado. No se ha enviado nada.');
    }
}

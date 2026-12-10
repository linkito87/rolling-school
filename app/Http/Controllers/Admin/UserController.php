<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\Notice;
use App\Models\ClassGroup;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function show(User $user)
    {
        $user->load('students.subscription', 'students.level');

        return view('admin.users.show', ['title' => $user->displayName(), 'person' => $user, 'payments' => $user->payments()->with('items')->get()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => ['required', 'email:filter', 'max:190', Rule::unique('users')->ignore($user->id)],
            'phone' => 'nullable|string|max:30', 'tax_id' => 'nullable|string|max:20', 'address' => 'nullable|string|max:190',
        ]);
        $data['email'] = User::normalizeEmail($data['email']);
        $user->update($data);

        return back()->with('ok', 'Cuenta guardada.');
    }

    public function team()
    {
        return view('admin.users.team', ['title' => 'Equipo', 'team' => User::where(fn ($q) => $q->whereIn('role', ['monitor', 'admin'])->orWhereIn('email', array_filter(array_merge(config('school.admins'), [config('school.superadmin')]))))->withCount('classGroups')->orderBy('name')->get()]);
    }

    public function addMember(Request $request)
    {
        $data = $request->validate(['email' => 'required|email:filter|max:190', 'name' => 'nullable|string|max:120', 'role' => 'required|in:monitor,admin', 'notify' => 'nullable|boolean']);
        $user = User::forVerifiedEmail($data['email'], $data['name'] ?? null);
        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Esa persona es el superadmin.');
        }
        $user->update(['role' => $data['role']]);
        Audit::log('team.add', $user->email, $data['role']);
        $link = url($data['role'] === 'monitor' ? '/monitor' : '/admin');
        if ($request->boolean('notify')) {
            Mail::to($user->email)->send(new Notice('Ya tienes acceso a Rolling School', [
                'Hola'.($user->name ? ' '.$user->name : '').', te hemos dado acceso como '.mb_strtolower(User::ROLES[$data['role']]).'.',
                $data['role'] === 'monitor' ? 'Desde la app de monitores verás tus clases y podrás pasar lista.' : 'Desde el panel podrás gestionar alumnos, clases y cobros.',
                'Entra con este email: te enviaremos un código cada vez. En el móvil puedes instalarla como app.',
            ], $link, 'Entrar'));
        }

        return back()->with('ok', $user->email.' ya es '.mb_strtolower(User::ROLES[$data['role']]).'. '.($request->boolean('notify') ? 'Le hemos enviado su enlace: ' : 'Entra en ').$link.'.');
    }

    public function role(Request $request, User $user)
    {
        $role = $request->validate(['role' => ['required', Rule::in(array_keys(User::ROLES))]])['role'];
        if ($user->isSuperAdmin()) {
            return back()->with('error', 'El superadmin no se puede cambiar ni quitar desde aquí.');
        }
        if ($user->id === $request->user()->id && $role !== 'admin') {
            return back()->with('error', 'No puedes quitarte a ti mismo el rol de administrador.');
        }
        $old = $user->role;
        $user->update(['role' => $role]);
        Audit::log('team.role', $user->email, $old.' → '.$role);

        return back()->with('ok', 'Rol actualizado.');
    }

    /** Quitar del equipo: deja de ser monitor/admin (su cuenta y su historial se conservan). */
    public function removeMember(Request $request, User $user)
    {
        if ($user->isSuperAdmin() || in_array($user->email, config('school.admins'), true)) {
            return back()->with('error', 'Esta persona es administradora fija y no se puede quitar desde aquí.');
        }
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'No puedes quitarte a ti mismo del equipo.');
        }
        $groups = ClassGroup::where('monitor_id', $user->id)->update(['monitor_id' => null]);
        $user->update(['role' => 'member']);
        Audit::log('team.remove', $user->email, $groups ? $groups.' clases sin monitor' : null);

        return back()->with('ok', $user->displayName().' ya no está en el equipo.'.($groups ? ' Asigna monitor a sus '.$groups.' clases.' : ''));
    }
}

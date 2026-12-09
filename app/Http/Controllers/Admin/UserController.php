<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Http\Request;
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

        return back()->with('ok', 'Titular guardado.');
    }

    public function team()
    {
        return view('admin.users.team', ['title' => 'Equipo', 'team' => User::where(fn ($q) => $q->whereIn('role', ['monitor', 'admin'])->orWhereIn('email', array_filter(array_merge(config('school.admins'), [config('school.superadmin')]))))->withCount('classGroups')->orderBy('name')->get()]);
    }

    public function addMember(Request $request)
    {
        $data = $request->validate(['email' => 'required|email:filter|max:190', 'name' => 'nullable|string|max:120', 'role' => 'required|in:monitor,admin']);
        $user = User::forVerifiedEmail($data['email'], $data['name'] ?? null);
        if ($user->isSuperAdmin()) {
            return back()->with('error', 'Esa persona es el superadmin.');
        }
        $user->update(['role' => $data['role']]);
        Audit::log('team.add', $user->email, $data['role']);

        return back()->with('ok', $user->email.' ya es '.mb_strtolower(User::ROLES[$data['role']]).'. Puede entrar con su email en '.url('/entrar').'.');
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
}

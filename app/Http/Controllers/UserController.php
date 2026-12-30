<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\Role;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class UserController extends Controller
{
    public function __construct(private Audit $audit) {}

    public function index()
    {
        return view('users.index', ['rows' => User::with('roles', 'institution')->orderBy('name')->get()]);
    }

    public function create()
    {
        return $this->edit(new User(['is_active' => true]));
    }

    public function edit(User $user)
    {
        return view('users.form', ['u' => $user, 'roles' => Role::orderBy('id')->get(), 'institutions' => Institution::where('is_active', true)->orderBy('name')->get()]);
    }

    public function store(Request $r)
    {
        return $this->save($r, new User);
    }

    public function update(Request $r, User $user)
    {
        return $this->save($r, $user);
    }

    public function reset2fa(User $user)
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null])->save();
        $this->audit->log('penonaktifan_dua_langkah', $user);

        return back()->with('success', 'Verifikasi dua langkah pengguna ini dinonaktifkan.');
    }

    private function save(Request $r, User $u)
    {
        $d = $r->validate(['name' => 'required|string|min:3|max:150', 'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($u->id)], 'position' => 'nullable|string|max:150', 'institution_id' => 'nullable|exists:institutions,id',
            'password' => [$u->exists ? 'nullable' : 'required', 'confirmed', Password::defaults()], 'roles' => 'required|array|min:1', 'roles.*' => 'integer|exists:roles,id']);
        $superId = Role::where('name', 'super_admin')->value('id');
        $keepsSuper = in_array($superId, $d['roles']) && $r->boolean('is_active');
        if ($u->exists && $u->hasRole('super_admin') && ! $keepsSuper && User::withRole('super_admin')->where('users.id', '!=', $u->id)->doesntExist()) {
            throw ValidationException::withMessages(['roles' => 'Harus ada minimal satu Super Admin yang aktif.']);
        }
        if (in_array($superId, $d['roles']) && ! $r->user()->hasRole('super_admin')) {
            throw ValidationException::withMessages(['roles' => 'Hanya Super Admin yang dapat memberikan role Super Admin.']);
        }
        if ($u->exists && $u->hasRole('super_admin') && ! $r->user()->hasRole('super_admin')) {
            abort(403);
        }
        $before = $u->exists ? $u->only('name', 'email', 'is_active') + ['roles' => $u->roles->pluck('name')->all()] : [];
        DB::transaction(function () use ($u, $d, $r, $before) {
            $u->fill(collect($d)->only('name', 'email', 'position', 'institution_id')->all() + ['is_active' => $r->boolean('is_active')]);
            if ($d['password'] ?? null) {
                $u->password = $d['password'];
            }
            $u->save();
            $u->roles()->sync($d['roles']);
            if (! $u->is_active) {
                $u->tokens()->delete();
            }
            $this->audit->log($before ? 'perubahan_pengguna' : 'pembuatan_pengguna', $u, $before, $u->only('name', 'email', 'is_active') + ['roles' => $u->roles()->pluck('name')->all()]);
        });

        return redirect()->route('users.index')->with('success', 'Data pengguna disimpan.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Permission;
use App\Models\Role;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoleController extends Controller
{
    public function __construct(private Audit $audit) {}

    public function index()
    {
        return view('roles.index', ['roles' => Role::with('permissions')->withCount('users')->orderBy('id')->get(), 'permissions' => Permission::orderBy('id')->get()->groupBy('group')]);
    }

    public function store(Request $r)
    {
        $d = $r->validate(['label' => 'required|string|min:3|max:100|unique:roles,label', 'description' => 'nullable|string|max:300']);
        $role = Role::create($d + ['name' => Str::slug($d['label'], '_').'_'.Str::lower(Str::random(4))]);
        $this->audit->log('pembuatan_role', $role, after: $d);

        return back()->with('success', 'Role dibuat. Tentukan permission-nya di bawah.');
    }

    public function update(Request $r, Role $role)
    {
        abort_if($role->name === 'super_admin', 403, 'Super Admin selalu memiliki seluruh permission.');
        $d = $r->validate(['permissions' => 'array', 'permissions.*' => 'integer|exists:permissions,id']);
        $before = $role->permissions->pluck('name')->all();
        $role->permissions()->sync($d['permissions'] ?? []);
        $this->audit->log('perubahan_role', $role, ['permission' => $before], ['permission' => $role->permissions()->pluck('name')->all()]);

        return back()->with('success', "Permission {$role->label} disimpan.");
    }

    public function destroy(Role $role)
    {
        abort_if($role->is_system || $role->users()->exists(), 422, 'Role bawaan atau role yang masih dipakai tidak dapat dihapus.');
        DB::transaction(function () use ($role) {
            $this->audit->log('penghapusan_role', $role, before: ['label' => $role->label]);
            $role->permissions()->detach();
            $role->delete();
        });

        return back()->with('success', 'Role dihapus.');
    }
}

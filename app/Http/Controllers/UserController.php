<?php
namespace App\Http\Controllers;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
class UserController extends Controller {
 public function index() { return Inertia::render('Users',['users'=>User::orderBy('role')->orderBy('name')->get(['id','name','username','email','phone_number','role','dusun','rt','rw','must_change_password','created_at'])]); }
 public function store(Request $request) { User::create($this->validated($request,true)); return back()->with('success','Pengguna ditambahkan.'); }
 public function update(Request $request, User $user) { $user->update($this->validated($request,false,$user)); return back()->with('success','Pengguna diperbarui.'); }
 public function destroy(Request $request, User $user) { abort_if($user->id===$request->user()->id,422,'Tidak bisa menghapus akun sendiri.'); $user->delete(); return back()->with('success','Pengguna dihapus.'); }
 private function validated(Request $request,bool $create,?User $user=null): array {
  $d=$request->validate(['name'=>'required|string|max:150','username'=>['required','string','max:50',Rule::unique('users')->ignore($user)],
   'email'=>['nullable','email',Rule::unique('users')->ignore($user)],'phone_number'=>'nullable|string|max:30',
   'role'=>'required|in:ADMIN,PENARIK,PENGGUNA','dusun'=>'nullable|string|max:100','rt'=>'nullable|string|max:10','rw'=>'nullable|string|max:10',
   'password'=>$create?'required|min:12':'nullable|min:12']);
  if(empty($d['password'])) unset($d['password']); else $d['must_change_password']=true;
  return $d;
 }
}

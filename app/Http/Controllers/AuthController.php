<?php
namespace App\Http\Controllers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
class AuthController extends Controller {
 public function login() { return Inertia::render('Login'); }
 public function attempt(Request $request) {
  $data=$request->validate(['username'=>'required|string','password'=>'required|string']);
  if (!Auth::attempt($data,$request->boolean('remember')))
   return back()->withErrors(['username'=>'Username atau password salah.'])->onlyInput('username');
  $request->session()->regenerate();
  return redirect()->intended(route('dashboard'));
 }
 public function logout(Request $request) { Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken(); return redirect('/'); }
 public function changePassword() { return Inertia::render('ChangePassword'); }
 public function updatePassword(Request $request) {
  $data=$request->validate(['current_password'=>'required','password'=>'required|min:12|confirmed']);
  abort_unless(Hash::check($data['current_password'],$request->user()->password),422,'Password lama salah.');
  $request->user()->update(['password'=>$data['password'],'must_change_password'=>false]);
  return redirect()->route('dashboard')->with('success','Password berhasil diganti.');
 }
}

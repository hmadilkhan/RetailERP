<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = '/dashboard';

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    public function showLoginForm()
    {
        return view('auth.sabify-login');
    }

    /*
     * Neeche wale teen methods pehle sirf live ke vendor/laravel/ui/auth-backend/AuthenticatesUsers.php
     * me haath se likhe the (vendor git me nahi — local / composer update pe asal trait aa jata:
     * "The email field is required"). Ab yahan — trait ke methods ko override karte hain, live jaisa hi.
     */

    public function username()
    {
        return 'username';
    }

    protected function authenticated(Request $request, $user)
    {
        // Logout Devices
        // Auth::logoutOtherDevices($request->password);
        $get_authorize = DB::table('user_authorization')->where(['user_id' => $user->id, 'status_id' => 1])->get();

        if ($get_authorize->count() > 0) {
            $get_authen_id = DB::table("user_authentication")->insertGetId(['user_id' => $user->id, 'authorization_id' => $get_authorize[0]->authorization_id, 'password' => $user->password, 'username' => $user->username, 'login_datetime' => date("Y-m-d H:i:s"), 'logout_datetime' => date("Y-m-d H:i:s"), 'ip_address' => $this->getIp()]);

            $settings = DB::table("settings")->where("company_id", $get_authorize[0]->company_id)->get();
            $get_role_id = DB::table("user_authorization")->where('user_id', $user->id)->get();
            $get_image = DB::table("user_details")->where('id', $user->id)->get();
            $settings = !empty($settings) ? json_decode($settings[0]->data) : '';
            $currency = !empty($settings) ? $settings->currency : 'Rs.';

            session(['userid' => $user->id, 'company_id' => $get_authorize[0]->company_id, "branch" => $get_authorize[0]->branch_id, 'authenticated_id' => $get_authen_id, 'login_msg' => 'Welcome to ' . $user->username, 'roleId' => $get_role_id[0]->role_id, 'image' => $get_image[0]->image, 'settings' => (!empty($settings) ? $settings : []), "currency" => $currency]);

            return redirect()->intended($this->redirectPath());
        } else {
            return $this->sendFailedLoginResponse($request);
        }
    }

    public function getIp()
    {
        foreach (array('HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_FORWARDED', 'HTTP_X_CLUSTER_CLIENT_IP', 'HTTP_FORWARDED_FOR', 'HTTP_FORWARDED', 'REMOTE_ADDR') as $key) {
            if (array_key_exists($key, $_SERVER) === true) {
                foreach (explode(',', $_SERVER[$key]) as $ip) {
                    $ip = trim($ip); // just to be safe
                    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                        return $ip;
                    }
                }
            }
        }
    }

    // public function login(Request $request)
    // {
       
    //     $this->validate($request, [
    //         'username' => 'required',
    //         'password' => 'required',
    //     ]);
    //     Auth::logoutOtherDevices($request->password);
    //     $user = User::where('username', $request->input('username'))->first();
    //     // if ($user->isLoggedIn == 1) {
             
    //     //     // \Session::flash('message', 'Your are already login from other device. Please logout first');
    //     //     return redirect()->to('/login')->with('message', 'Your are already login from other device. Please logout first');
    //     // }
    //     if (auth()->guard('web')->attempt(['username' => $request->input('username'), 'password' => $request->input('password')])) {

            
    //         $get_authorize = DB::table('user_authorization')->where(['user_id'=>$user->id,'status_id'=>1])->get();
            
    //         if($get_authorize->count() > 0){
    //             $get_authen_id =  DB::table("user_authentication")->insertGetId(['user_id'=>$user->id, 'authorization_id'=>$get_authorize[0]->authorization_id,'password'=>$user->password,'username'=>$user->username,'login_datetime'=>date("Y-m-d H:i:s"),'logout_datetime'=>date("Y-m-d H:i:s")]);
               
    //             $get_role_id = DB::table("user_authorization")->where('user_id',$user->id)->get();
    //             $get_image = DB::table("user_details")->where('id',$user->id)->get();
    
    //             session(['userid'=>$user->id,'company_id'=>$get_authorize[0]->company_id,"branch"=>$get_authorize[0]->branch_id,'authenticated_id'=>$get_authen_id,'login_msg'=> 'Welcome to '.$user->username,'roleId'=>$get_role_id[0]->role_id,'image' => $get_image[0]->image]);
    //         }
    //         // User::where('id', $user->id)->update(['isLoggedIn' => 1]);
    //         return redirect()->intended($this->redirectPath());
    //     }
    //     \Session::put('login_error', 'Your email and password wrong!!');
    //     return back();

    // }

    // public function logout(Request $request)
    // {
    //     $user = User::where('username', $request->input('username'))->first();
    //     User::where('id', auth()->user()->id)->update(['isLoggedIn' => 0]);
    //     \Session::flush();
    //     \Session::put('success', 'Logout Successful!');
    //     return redirect()->to('/login');
    // }
}

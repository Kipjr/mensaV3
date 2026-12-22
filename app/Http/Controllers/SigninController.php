<?php

namespace App\Http\Controllers;

use App\Mail\SigninCancelled;
use App\Mail\SigninConfirmed;
use App\Mail\SigninConformation;
use App\Models\Mensa;
use App\Models\MensaExtraOption;
use App\Models\MensaUser;
use App\Models\User;
use App\Traits\Logger;
use App\Helpers\MSGraphAPI\Application as AzureAppInfo;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SigninController extends Controller
{
    use Logger;

    public function mailSignin(Request $request, $userToken){
        try {
            $mensaUser = MensaUser::where('confirmation_code', $userToken)->firstOrFail();
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Inschrijving niet gevonden!');
        }

        // An introduction is an attendee in its own right. Do not treat
        // the other introductions for the same member as a nested intro.
        $introUser = $mensaUser->is_intro ? null : $mensaUser->intros()->first();

        return $this->handleSignin($request, $mensaUser, $introUser);
    }

    public function newSignin(Request $request, $mensaId, $userId = null){
        if (Auth::check() && Auth::user()->service_user) {
            $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));

            if (!in_array($request->ip(), $allowedIps, true)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                abort(403);
            }
        }

        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        // We create a generic mensa user which we can later copy from
        $mensaUser = new MensaUser();
        $mensaUser->paid = false;
        $mensaUser->cooks = false;
        $mensaUser->is_intro = false;
        $mensaUser->confirmed = false;
        // We also generate a confirmation link, this will be used both for signing in and out
        $mensaUser->confirmation_code = bin2hex(random_bytes(32));
        // We associate the user to a mensa (or the other way around, not like it matters)
        $mensaUser->mensa()->associate($mensa);

        // If the user is a service user, we want to block it.
        if(Auth::check() && Auth::user()->service_user && $userId == null){
            return redirect(route('home'))->with('error', 'Je kan jezelf niet inschrijven!');
        }

        // We can give some feedback for if the mensa is full
        if ($mensaUser->id == null && $mensa->max_users <= $mensa->users()->count()) {
            $request->session()->flash('warning', 'Deze mensa zit vol!');
        }

        $user = Auth::user();

        // If the user is a mensa admin, we allow him to sign someone else in by Entra object ID
        if($userId != null && Auth::check() && (Auth::user()->mensa_admin || Auth::user()->service_user)){
            try {
                $azureAppInfo = new AzureAppInfo;
                $user = $azureAppInfo->getAzureUserBy('id', $userId);

                if ($user === null) {
                    return redirect(route('home'))->with('error', 'Persoon niet gevonden!');
                }

                $request->session()->flash('extra_user_id', $user->id);
            } catch(ModelNotFoundException $e){
                return redirect(route('home'))->with('error', 'Persoon niet gevonden!');
            }
            $mensaUser->user()->associate($user);
            $mensaUser->confirmed = true;
            $mensaUser->allergies = $user->allergies;
            $mensaUser->extra_info = $user->extra_info;
        } elseif (Auth::check() && !Auth::user()->service_user) {
            // The UUID user_id foreign key must reference the authenticated user.
            $user = Auth::user();
            $mensaUser->user()->associate($user);
        } else {
            // Anonymous sign-ins must resolve an Entra user by email before saving.
            $mensaUser->user()->associate(new User());
        }

        // If the signin is new we can fill in some default values like allergies and such
        if($user != null){
            $mensaUser->vegetarian = $user->vegetarian;
            $mensaUser->allergies = $user->allergies;
            $mensaUser->extra_info = $user->extra_info;
        }


        // We replicate the mensa user, which makes everything easier for us
        $introUser = $mensaUser->replicate();
        $introUser->is_intro = true;


        $restoreMain = false;
        $restoreIntro = false;

        if($request->isMethod('post')) {
            // If we already got POST data, we want to process some stuff
            // If no Entra user was selected and an email is provided, resolve the Entra account
            if($userId == null && $request->filled('email')){
                $azureAppInfo = new AzureAppInfo;
                $user = $azureAppInfo->getAzureUserBy('email', $request->input('email'));
                // We check if the user can be found in Azure, and if not, we return back to the form with an error message
                if($user == null){
                    $mensaUser->user()->associate(new User());
                    $request->session()->flash('error', 'Deze email is niet gevonden! Als je denkt dat dit een fout is, neem dan contact op met '.config('mensa.contact.mail').'.');
                    return view('signin', compact('mensaUser', 'introUser'));
                }

                $mensaUser->user()->associate($user);
                $introUser->user()->associate($user);

                // Otherwise we update the mensaUser and introUser
            }

            // If the person is logged in and the same user as we want to sign in we confirm it
            if(Auth::check() && Auth::user()->id === $mensaUser->user_id){
                $mensaUser->confirmed = true;
                if ($introUser) {
                    $introUser->confirmed = true;
                }
            }

            // Then we check if we haven't found a previous signin of the user
            /* @var $possibleDuplicate MensaUser */
            $possibleDuplicate = $mensa->users()
                ->withTrashed()
                ->where('user_id', $mensaUser->user_id)
                ->where('is_intro', '0')->first();

            if ($possibleDuplicate != null) {
                $mensaUser = $possibleDuplicate;
                $mensaUser->setCreatedAt(Carbon::now());
                $restoreMain = $possibleDuplicate->trashed();

                // Reuse a previous intro when one exists. Restoration is deferred
                // until the capacity check and writes run in one transaction.
                $possibleIntro = $possibleDuplicate->intros()->withTrashed()->first();
                if ($possibleIntro !== null) {
                    $introUser = $possibleIntro;
                    $restoreIntro = $request->has('intro') && $possibleIntro->trashed();
                }

                $request->session()->flash('warning', 'We hebben een oude inschrijving voor deze mensa van je gevonden, deze hebben we geupdatet!');
            }
        }


        return $this->handleSignin($request, $mensaUser, $introUser, $restoreMain, $restoreIntro);
    }


    public function editSignin(Request $request, $mensaId, $mensaUserId)
    {
        try {
            $mensa = Mensa::findOrFail($mensaId);
            $mensaUser = $mensa->users()->where('id', $mensaUserId)->firstOrFail();
            $request->session()->flash('extra_user_id', $mensaUser->user_id);
        } catch (ModelNotFoundException $e) {
            return redirect(route('home'))->with('error', 'Inschrijving niet gevonden!');
        }

        $user = Auth::user();

        if ($user && $user->service_user) {
            $allowedIps = array_filter(config('mensa.service_users.whitelisted_ips', []));

            if (!in_array($request->ip(), $allowedIps, true)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                abort(403);
            }
        }

        $canManageOthers = $user && ($user->mensa_admin || $user->service_user);
        $isOwnRegistration = $user && $user->id === $mensaUser->user_id;

        if (!$canManageOthers && !$isOwnRegistration) {
            return redirect(route('home'))->with('error', 'Je mag deze inschrijving niet wijzigen!');
        }

        return $this->handleSignin(
            $request,
            $mensaUser,
            $mensaUser->is_intro ? null : $mensaUser->intros()->first()
        );
    }


    /* @var $mensa Mensa */
    /* @var $mensaUser MensaUser */
    /* @var $introUser MensaUser */
    private function handleSignin(Request $request, $mensaUser, $introUser = null, $restoreMain = false, $restoreIntro = false){
        $mensa = $mensaUser->mensa;
        // Cancellation always blocks registrations. Admins/operators may still add users after closing.
        $canManageClosedMensa = Auth::check() && (Auth::user()->mensa_admin || Auth::user()->service_user);
        if ($mensa->cancelled || (($mensa->closed || $mensa->isClosed()) && !$canManageClosedMensa)) {
            $route = (Auth::check() && (Auth::user()->mensa_admin || Auth::user()->service_user)) ?
                route('mensa.signins', ['mensaId' => $mensa->id]) :
                route('home');
            return redirect($route)->with('error', 'Deze mensa is al gesloten!');
        }

        // If method is get we want to just show the view
        if($request->isMethod('get')) {
            return view('signin', compact('mensaUser', 'introUser'));
        }

        // Since we know it is not a GET method now, we continue and sign the person in.

        // First we validate the request for the user itself
        $emailRequired = !Auth::check() ||
            ($mensaUser->user->email === null && Auth::user()->id === $mensaUser->user_id);

        $request->validate([
            'email' => ($emailRequired ? 'required' : 'nullable') . '|email',
            'allergies' => 'nullable|string|max:191',
            'extrainfo' => 'nullable|string|max:191',
            'extra' => 'sometimes|array',
            'extra.*' => 'integer|exists:mensa_extra_options,id',
        ]);

        // And if we have an intro validate those as well
        if($request->has('intro')){
            $request->validate([
                'intro_allergies' => 'nullable|string|max:191',
                'intro_extrainfo' => 'nullable|string|max:191',
                'intro_extra' => 'sometimes|array',
                'intro_extra.*' => 'integer|exists:mensa_extra_options,id',
            ]);
        }


        $isNewIntro = $introUser && (!$introUser->exists || $restoreIntro);
        $beforeIntro = $introUser ? [
            'vegetarian' => (bool) $introUser->vegetarian,
            'allergies' => $introUser->allergies,
            'extra_info' => $introUser->extra_info,
        ] : [];

        // Capture the previous values before changing the registration.
        $beforeRegistration = [
            'confirmed' => (bool) $mensaUser->confirmed,
            'is_intro' => (bool) $mensaUser->is_intro,
            'cooks' => (bool) $mensaUser->cooks,
            'dishwasher' => (bool) $mensaUser->dishwasher,
            'vegetarian' => (bool) $mensaUser->vegetarian,
            'allergies' => $mensaUser->allergies,
            'extra_info' => $mensaUser->extra_info,
        ];

        // We need to update late, because we might retrieve a new mensaUser when we find a duplicate.
        $mensaUser->cooks = (Auth::check() && (Auth::user()->mensa_admin || Auth::user()->service_user)) &&
            (bool) $request->has('cooks');
        $mensaUser->dishwasher = (bool) $request->has('dishwasher');
        $mensaUser->vegetarian = (bool) $request->has('vegetarian');
        $mensaUser->allergies = $request->input('allergies');
        $mensaUser->extra_info = $request->input('extrainfo');

        $isNewRegistration = !$mensaUser->exists || $restoreMain;

        $capacityExceeded = DB::transaction(function () use ($mensa, $mensaUser, $introUser, $request, $restoreMain, $restoreIntro) {
            // Lock the dinner row so concurrent registrations cannot both use
            // the same remaining capacity.
            $lockedMensa = Mensa::whereKey($mensa->id)->lockForUpdate()->firstOrFail();

            $addedUsers = $restoreMain || !$mensaUser->exists ? 1 : 0;
            if ($request->has('intro') && $introUser) {
                $addedUsers += $restoreIntro || !$introUser->exists ? 1 : 0;
            }

            if ($lockedMensa->users()->count() + $addedUsers > $lockedMensa->max_users) {
                return true;
            }

            if ($restoreMain) {
                $mensaUser->restore();
            }

            if ($request->has('intro') && $restoreIntro && $introUser) {
                $introUser->restore();
            }

            $mensaUser->save();
            $mensaUser->extraOptions()->sync(
                $this->getValidExtraOptionIds($lockedMensa, $request->input('extra', []))
            );

            if ($request->has('intro') && $introUser) {
                $introUser->intro_parent_user_id = $mensaUser->user_id;
                $introUser->confirmation_code = $mensaUser->confirmation_code;
                $introUser->dishwasher = $mensaUser->dishwasher;
                $introUser->vegetarian = (bool) $request->has('intro_vegetarian');
                $introUser->allergies = $request->input('intro_allergies');
                $introUser->extra_info = $request->input('intro_extrainfo');
                $introUser->save();
                $introUser->extraOptions()->sync(
                    $this->getValidExtraOptionIds($lockedMensa, $request->input('intro_extra', []))
                );
            } elseif (!$mensaUser->is_intro) {
                MensaUser::where('mensa_id', $mensaUser->mensa_id)
                    ->where('user_id', $mensaUser->user_id)
                    ->where('is_intro', true)
                    ->delete();
            }

            return false;
        });

        if ($capacityExceeded) {
            $request->flash();
            $request->session()->flash('error', 'Deze mensa zit vol!');
            return view('signin', compact('mensaUser', 'introUser'));
        }

        if ($isNewRegistration) {
            if (Auth::check() && $mensaUser->user_id === Auth::id()) {
                $request->session()->flash('info', 'Je hebt jezelf succesvol ingeschreven!');
            } elseif (!$mensaUser->confirmed) {
                $request->session()->flash(
                    'info',
                    'We hebben voor verificatie een bevestigingsmailtje gestuurd naar het opgegeven emailadres. Zorg dat je deze binnen 15 minuten bevestigt!'
                );
            } else {
                $request->session()->flash(
                    'info',
                    'Persoon succesvol ingeschreven! We hebben een bevestigingsmailtje gestuurd naar het opgegeven emailadres.'
                );
            }
        }

        if ($mensaUser->wasRecentlyCreated) {
            $this->log(
                $mensa,
                $mensaUser->user->name .
                ($mensaUser->confirmed ? ' is ingeschreven.' : ' heeft gereserveerd en moet zich nog bevestigen.')
            );
        } else {
            $this->log($mensa, 'De inschrijving van ' . $mensaUser->user->name . ' is aangepast.');
        }

        \App\Support\Audit::record($isNewRegistration ? 'mensa.signup.created' : 'mensa.signup.updated', $mensaUser, $isNewRegistration ? [] : $beforeRegistration, [
            'confirmed' => (bool) $mensaUser->confirmed,
            'is_intro' => (bool) $mensaUser->is_intro,
            'cooks' => (bool) $mensaUser->cooks,
            'dishwasher' => (bool) $mensaUser->dishwasher,
        ], ['mensa_id' => $mensa->id]);
        if ($request->has('intro') && $introUser) {
            \App\Support\Audit::record($isNewIntro ? 'mensa.intro.created' : 'mensa.intro.updated', $introUser, $isNewIntro ? [] : $beforeIntro, [
                'vegetarian' => (bool) $introUser->vegetarian,
                'allergies' => $introUser->allergies,
                'extra_info' => $introUser->extra_info,
            ], ['mensa_id' => $mensa->id]);
        }

        // Do the sending stuffz
        if($mensaUser->user->email != null){
            if(!$mensaUser->confirmed){
                Mail::to($mensaUser->user)->send(new SigninConformation($mensaUser));
            } else {
                Mail::to($mensaUser->user)->send(new SigninConfirmed($mensaUser));
            }
        }

        $route = (Auth::check() && (Auth::user()->mensa_admin || Auth::user()->service_user)) ?
            route('mensa.signins', ['mensaId' => $mensa->id]) :
            route('home');
        return redirect($route);
    }

    private function getValidExtraOptionIds(Mensa $mensa, array $optionIds): array
    {
        $validIds = [];

        foreach ($optionIds as $optionId) {
            $extraOption = $mensa->extraOptions()->find($optionId);

            if ($extraOption) {
                $validIds[] = $extraOption->id;
            }
        }

        return $validIds;
    }

    public function signout(Request $request){
        if(!Auth::check()){
            return redirect(route('home'));
        }

        try {
            $mensa = Mensa::findOrFail($request->input('id'));
            $mensaUser = $mensa->users()
                ->where('user_id', Auth::id())
                ->where('is_intro', false)
                ->firstOrFail();
        } catch(ModelNotFoundException $e){
            return redirect(route('home'));
        }

        // We don't want people to be able to sign out even after mensa is closed. This is annoying for the cooks
        // when they have already bought stuff with their budget.
        if($mensa->isClosed()){
            return redirect(route('home'))->with('error', 'Deze mensa is gesloten en je kan je hiervoor dus niet meer uitschrijven.');
        }

        \App\Support\Audit::record('mensa.signup.deleted', $mensaUser, ['deleted' => false], ['deleted' => true], ['mensa_id' => $mensa->id]);

        // This is just a soft-delete. This is because we might need to retrieve information later.
        DB::transaction(function () use ($mensaUser) {
            MensaUser::where('mensa_id', $mensaUser->mensa_id)
                ->where('user_id', $mensaUser->user_id)
                ->where('is_intro', true)
                ->delete();
            $mensaUser->delete();
        });

        // Log the signout
        $this->log($mensa, Auth::user()->name.' is uitgeschreven.');

        // Send signout email
        if($mensaUser->user->email != null) {
            Mail::to($mensaUser->user)->send(new SigninCancelled($mensaUser));
        }

        $request->session()->flash('info', 'Je hebt jezelf succesvol uitgeschreven!');

        return redirect(route('home'));
    }
}

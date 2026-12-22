<?php
/**
 * Created by PhpStorm.
 * User: SubSide
 * Date: 1-3-2018
 * Time: 15:26
 */

namespace App\Http\Controllers;

use App\Mail\MensaState;
use App\Mail\SigninCancelled;
use App\Models\Mensa;
use App\Models\MensaUser;
use App\Services\MensaCookService;
use App\Services\MensaLifecycleService;
use App\Helpers\MSGraphAPI\Application as AzureAppInfo;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MensaAdminController extends MensaCookController
{

    public function __construct()
    {
        parent::__construct();
        $this->middleware('IsAdmin')->except([
            'togglePaid',
            'removeSignin',
            'newSignin',
            'requestUserLookup',
            'bulkSignin',
            'approveCook',
            'cancelMensa',
            'cancel',
            'uncancel',
        ]);
        $this->middleware('IsOperator')->only([
            'togglePaid',
            'removeSignin',
            'newSignin',
            'requestUserLookup',
            'bulkSignin',
            'approveCook',
            'cancelMensa',
            'cancel',
            'uncancel',
        ]);
    }

    public function showLogs(Request $request, $mensaId){
        try {
            /* @var $mensa Mensa */
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden.');
        }

        $logs = $mensa->logs()->orderBy('created_at', 'DESC')->get();
        $auditLogs = \App\Models\AuditLog::with('actor')
            ->where(function ($query) use ($mensa) {
                $query->where(function ($subject) use ($mensa) {
                    $subject->where('subject_type', Mensa::class)
                        ->where('subject_id', (string) $mensa->id);
                })->orWhereJsonContains('metadata->mensa_id', $mensa->id);
            })
            ->latest('created_at')
            ->get();
        return view('mensae.logs', compact('mensa', 'logs', 'auditLogs'));
    }

    public function togglePaid(Request $request, $mensaId){
        try {
            /* @var $mensaUser MensaUser */
            $mensaUser = MensaUser::findOrFail($request->get('id'));
        } catch(ModelNotFoundException $e){
            return response()->json([
                'error' => 'MensaUser niet gevonden!'
            ]);
        }

        if ((string) $mensaUser->mensa_id !== (string) $mensaId) {
            return response()->json(['error' => 'MensaUser niet gevonden!'], 404);
        }

        if($mensaUser->mensa->closed){
            return response()->json(['error' => 'Deze mensa is al gesloten!']);
        }

        $mensaUser->paid = ($mensaUser->paid == $mensaUser->price()) ? 0 : $mensaUser->price();
        $mensaUser->save();

        // Log the payment change
        $this->log($mensaUser->mensa, ($mensaUser->is_intro?'Intro van ':'').$mensaUser->user->name.($mensaUser->paid?' heeft betaald.':' is op niet betaald gezet.'));

        return response()->json([
            'price' => '&euro;'.number_format($mensaUser->price(), 2),
            'paid' => $mensaUser->paid == $mensaUser->price()
        ]);
    }

    public function removeSignin(Request $request, $mensaId, $userId){
        try {
            $mUser = MensaUser::findOrFail($userId);
        } catch(ModelNotFoundException $e){
            return redirect(route('mensa.signins', ['mensaId' => $mensaId]))->with('error', 'Gebruiker niet gevonden!');
        }

        if ((string) $mUser->mensa_id !== (string) $mensaId) {
            return redirect(route('mensa.signins', ['mensaId' => $mensaId]))
                ->with('error', 'Gebruiker niet gevonden!');
        }

        if($mUser->mensa->closed){
            return redirect(route('mensa.overview', ['mensaId' => $mensaId]))->with('error', 'Deze mensa is al gesloten!');
        }

        if($request->isMethod('get')){
            return view('mensae.confirmsignout', compact('mUser'));
        }

        // Removing a main registration also removes its linked introductions.
        // Removing one introduction must not remove the other introductions.
        \App\Support\Audit::record('mensa.signup.deleted', $mUser, ['deleted' => false], ['deleted' => true], ['mensa_id' => $mUser->mensa_id]);
        DB::transaction(function () use ($mUser) {
            if (!$mUser->is_intro) {
                MensaUser::where('mensa_id', $mUser->mensa_id)
                    ->where('is_intro', true)
                    ->where(function ($query) use ($mUser) {
                        $query->where('intro_parent_user_id', $mUser->user_id)
                            ->orWhere('user_id', $mUser->user_id);
                    })
                    ->delete();
            }

            $mUser->delete();
        });

        // Log the deletion
        $this->log($mUser->mensa, $mUser->user->name.' is uitgeschreven.');

        // Send signout email
        Mail::to($mUser->user)->send(new SigninCancelled($mUser));

        return redirect(route('mensa.signins', ['mensaId' => $mensaId]))->with('info', $mUser->user->name.' is uitgeschreven!');
    }

    // This is for if you're an admin
    public function newSignin(Request $request, $mensaId){
        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        if($mensa->cancelled){
            return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))->with('error', 'Deze mensa is geannuleerd!');
        }

        if($request->isMethod('get')){
            return view('mensae.newsignin', compact('mensa'));
        }

        $request->validate([
            'user_id' => 'required|uuid',
        ]);

        if($request->has('bulk')){
            return redirect(route('mensa.newsignin.bulk', ['mensaId' => $mensa->id, 'userId' => $request->get('user_id')]));
        }

        return redirect(route('signin', ['mensaId' => $mensaId, 'userId' => $request->get('user_id')]));
    }

    public function requestUserLookup(Request $request){
        $request->validate(['name' => 'required|string|min:2|max:100']);
        $azureAppInfo = new AzureAppInfo();
        return response()->json($azureAppInfo->searchAzureUsers($request->get('name')));
    }

    public function printState(Request $request, $mensaId){
        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        if($request->isMethod("get")){
            return view('mensae.confirmprintstate', compact('mensa'));
        }

        // Remove unconfirmed registrations only when the operator confirms
        // printing the final state, never while rendering the preview.
        $mensa->users()->where('confirmed', '0')->delete();

        Mail::to(config('mensa.contact.printer'))->send(new MensaState($mensa));

        $mensa->closed = true;
        $mensa->closed_snapshot_at = now();
        $mensa->closed_budget_snapshot = $mensa->budget();
        $mensa->closed_signup_snapshot = $mensa->users()->count();
        $mensa->save();
        $cfoEmail = \App\Models\MensaSetting::value('cfo_email');
        if (is_string($cfoEmail) && filter_var($cfoEmail, FILTER_VALIDATE_EMAIL)) {
            Mail::raw('Mensa: ' . $mensa->title . "\nBudget at closing: €" . number_format($mensa->closed_budget_snapshot, 2) . "\nRegistrations at closing: " . $mensa->closed_signup_snapshot, function ($message) use ($cfoEmail, $mensa): void {
                $message->to($cfoEmail)->subject('Mensa financial closing: ' . $mensa->title);
            });
        }
        \App\Support\Audit::record('mensa.closed.manually', $mensa, ['closed' => false], [
            'closed_budget_snapshot' => $mensa->closed_budget_snapshot,
            'closed_signup_snapshot' => $mensa->closed_signup_snapshot,
        ]);

        // Log the printing of the state
        $this->log($mensa, 'Het wijzigen van de mensa is geblokkeerd i.v.m. het printen van de mensastaat');
        $this->log($mensa, 'Mensastaat uitgeprint.');

        return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))->with('info', 'Mensastaat is uitgeprint!');
    }

    public function printStatePreview(Request $request, $mensaId){

        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        // Preview is read-only. Unconfirmed registrations are removed
        // only after the final print action is submitted.
        return new MensaState($mensa);
    }

    public function openMensa(Request $request, $mensaId){
        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        if($request->isMethod('get')){
            return view('mensae.confirmreopen', compact('mensa'));
        }

        if(!$mensa->closed) {
            return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))->with('info', 'Deze mensa is al open!');
        }

        $mensa->closed = false;
        if ($mensa->max_users <= 0)
            $mensa->max_users = config('mensa.default.max_users');
        $mensa->save();

        $this->log($mensa, 'Mensa opnieuw geopend voor wijzigingen');
        return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))->with('info', 'Mensa geopend voor aanpassingen!');
    }

    public function closeMensa(Request $request, $mensaId){
        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        if($mensa->closed) {
            return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))->with('info', 'Deze mensa is al geopend!');
        }

        $mensa->closed = true;
        $mensa->closed_snapshot_at = now();
        $mensa->closed_budget_snapshot = $mensa->budget();
        $mensa->closed_signup_snapshot = $mensa->users()->count();
        $mensa->save();
        $cfoEmail = \App\Models\MensaSetting::value('cfo_email');
        if (is_string($cfoEmail) && filter_var($cfoEmail, FILTER_VALIDATE_EMAIL)) {
            Mail::raw('Mensa: ' . $mensa->title . "\nBudget at closing: €" . number_format($mensa->closed_budget_snapshot, 2) . "\nRegistrations at closing: " . $mensa->closed_signup_snapshot, function ($message) use ($cfoEmail, $mensa): void {
                $message->to($cfoEmail)->subject('Mensa financial closing: ' . $mensa->title);
            });
        }
        \App\Support\Audit::record('mensa.closed.manually', $mensa, ['closed' => false], [
            'closed_budget_snapshot' => $mensa->closed_budget_snapshot,
            'closed_signup_snapshot' => $mensa->closed_signup_snapshot,
        ]);

        $this->log($mensa, 'Mensa gesloten voor wijzigingen');
        return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))->with('info', 'Mensa gesloten voor aanpassingen!');
    }

    public function bulkSignin(Request $request, $mensaId, $userId)
    {
        try {
            $mensa = Mensa::findOrFail($mensaId);
        } catch (ModelNotFoundException $e) {
            return redirect(route('home'))->with('error', 'Mensa niet gevonden!');
        }

        if ($mensa->cancelled) {
            return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))
                ->with('error', 'Deze mensa is al gesloten!');
        }

        $azureAppInfo = new AzureAppInfo();
        $user = $azureAppInfo->getAzureUserBy('id', $userId);

        if ($user === null) {
            return redirect()->back()->with(
                'error',
                'Inschrijving niet gevonden! Als je denkt dat dit een fout is neem dan contact op met ' .
                config('mensa.contact.mail') . '.'
            );
        }

        if ($request->isMethod('get')) {
            return view('mensae.bulkenlistintros', compact('mensa', 'user'));
        }

        $validated = $request->validate([
            'intro' => 'required|array|min:1|max:999',
            'intro.*.allergies' => 'nullable|string|max:191',
            'intro.*.info' => 'nullable|string|max:191',
            'intro.*.vegetarian' => 'sometimes|accepted',
            'intro.*.option' => 'sometimes|array',
        ]);

        $introData = $validated['intro'];
        $count = count($introData);
        $confirmationCode = bin2hex(random_bytes(32));

        DB::transaction(function () use ($mensa, $user, $introData, $count, $confirmationCode) {
            $lockedMensa = Mensa::whereKey($mensa->id)->lockForUpdate()->firstOrFail();

            if ($lockedMensa->users()->count() + $count > $lockedMensa->max_users) {
                throw ValidationException::withMessages([
                    'intro' => 'Deze mensa heeft onvoldoende beschikbare plaatsen.',
                ]);
            }

            foreach ($introData as $data) {
                $introUser = new MensaUser();
                $introUser->is_intro = true;
                $introUser->cooks = false;
                $introUser->dishwasher = false;
                $introUser->paid = false;
                $introUser->confirmed = true;
                $introUser->mensa()->associate($lockedMensa);
                $introUser->user()->associate($user);
                $introUser->intro_parent_user_id = $user->id;
                $introUser->confirmation_code = $confirmationCode;
                $introUser->vegetarian = !empty($data['vegetarian']);
                $introUser->allergies = $data['allergies'] ?? null;
                $introUser->extra_info = $data['info'] ?? null;
                $introUser->save();
                \App\Support\Audit::record('mensa.intro.created', $introUser, [], [
                    'parent_user_id' => $user->id,
                    'allergies' => $introUser->allergies,
                    'extra_info' => $introUser->extra_info,
                ], ['mensa_id' => $lockedMensa->id]);

                foreach (array_keys($data['option'] ?? []) as $optionId) {
                    $extraOption = $lockedMensa->extraOptions()->find($optionId);

                    if (!$extraOption) {
                        throw ValidationException::withMessages([
                            'intro' => 'Een geselecteerde extra optie is ongeldig.',
                        ]);
                    }

                    $introUser->extraOptions()->attach($extraOption);
                }
            }
        });

        $this->log(
            $mensa,
            $count . ' intro' . ($count === 1 ? '' : 's') . ' ingeschreven voor ' . $user->name . '.'
        );

        return redirect(route('mensa.signins', ['mensaId' => $mensa->id]))
            ->with('info', $count . ' intro' . ($count === 1 ? '' : 's') . ' succesvol ingeschreven voor ' . $user->name . '!');
    }


    /**
     * Approve a pending cook request for this Mensa.
     */
    public function approveCook(Request $request, int $mensaId, int $mensaUserId, MensaCookService $cookService)
    {
        $registration = MensaUser::query()
            ->where('mensa_id', $mensaId)
            ->findOrFail($mensaUserId);

        $cookService->approve($registration, (int) $request->user()->id);

        return back()->with('info', 'Cook request approved.');
    }

    /**
     * Show the legacy cancellation confirmation page or perform cancellation.
     * Both legacy and workflow routes use the same lifecycle service.
     */
    public function cancelMensa(Request $request, int $mensaId, MensaLifecycleService $lifecycle)
    {
        $mensa = Mensa::findOrFail($mensaId);

        if ($request->isMethod('get')) {
            abort_if($mensa->cancelled, 409, 'Mensa is already cancelled.');

            return view('mensae.confirmcancel', compact('mensa'));
        }

        $lifecycle->cancel($mensa);

        return redirect()->route('mensa.overview', ['mensaId' => $mensa->id])
            ->with('info', 'Mensa cancelled.');
    }

    public function cancel(int $mensaId, MensaLifecycleService $lifecycle)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $lifecycle->cancel($mensa);

        return redirect()->route('mensa.overview', ['mensaId' => $mensa->id])
            ->with('info', 'Mensa cancelled.');
    }

    public function uncancel(int $mensaId, MensaLifecycleService $lifecycle)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $lifecycle->uncancel($mensa);

        return back()->with('info', 'Mensa cancellation reverted.');
    }

    public function archive(int $mensaId, MensaLifecycleService $lifecycle)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $lifecycle->archive($mensa);

        return back()->with('info', 'Mensa hidden from regular users.');
    }
}

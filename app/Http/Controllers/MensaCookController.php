<?php

namespace App\Http\Controllers;

use App\Mail\MensaCancelled;
use App\Mail\MensaPriceChanged;
use App\Models\Mensa;
use App\Models\MensaExtraOption;
use App\Models\MenuItem;
use App\Traits\Logger;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;

class MensaCookController extends Controller
{
    use Logger;

    public function __construct(){
        $this->middleware('auth');
        $this->middleware('IsOperator')->only(['edit', 'cancelMensa']);
    }

    public function showOverview(Request $request, $id){
        try {
            /* @var $mensa Mensa */
            if (is_string($id) && preg_match('/^\\d{4}-\\d{2}-\\d{2}$/', $id)) {
                return redirect()->route('mensa.date', ['date' => $id]);
            }
            $mensa = Mensa::findOrFail($id);
            if(Auth::user()->cant('softEdit', $mensa)){
                return redirect(route('home'))->with('error', 'Je hebt hier geen rechten voor!');
            }
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden.');
        }

        $users = $mensa->users()->count();
        $intros = $mensa->users()->where('is_intro', '1')->count();
        $cooks = count($mensa->cooks());
        $dishwashers = count($mensa->dishwashers());
        $vegetarians = $mensa->users()->where('vegetarian', '1')->count();
        $budget = $mensa->budget();
        $payingUsers = $mensa->payingUsers();
        $netPricePerPayingUser = $mensa->defaultBudgetPerPayingUser();
        $totalConsumptions = $mensa->users()->get()->sum(function ($mensaUser) {
            return $mensaUser->consumptions();
        });


        $unconfirmedUsers = $mensa->users()->onlyTrashed()->distinct()
            ->where('confirmed', '0')
            ->whereNotIn('user_id', $mensa->users()->get(['user_id'])->pluck('user_id'))
            ->get(['user_id', 'mensa_id']);


        $staffIds = $mensa->staff()->map(function($item){
            return $item->id;
        });

        return view('mensae.overview', compact('mensa', 'users', 'unconfirmedUsers', 'staffIds', 'vegetarians', 'intros', 'cooks', 'dishwashers', 'budget', 'payingUsers', 'netPricePerPayingUser', 'totalConsumptions'));
    }

    public function showSignins(Request $request, $id){
        try {
            /* @var $mensa Mensa */
            $mensa = Mensa::findOrFail($id);
            if(Auth::user()->cant('softEdit', $mensa)){
                return redirect(route('home'))->with('error', 'Je hebt hier geen rechten voor!');
            }
        } catch(ModelNotFoundException $e){
            return redirect(route('home'))->with('error', 'Mensa niet gevonden.');
        }

        $users = $mensa->users(true)->get();

        return view('mensae.signins', compact('mensa', 'users'));
    }

    public function edit(Request $request, $id = null)
    {
        $user = Auth::user();
        $isAdmin = (bool) $user->mensa_admin;
        $isOperator = $isAdmin || (bool) $user->service_user;

        if (!$isOperator || ($id === null && !$isAdmin)) {
            abort(403);
        }

        try {
            if ($id !== null) {
                $mensa = Mensa::findOrFail($id);
            } else {
                $mensa = new Mensa();
                $mensa->title = config('mensa.default.name');
                $mensa->food_options = \App\Models\MensaSetting::value('default_food_options', '');
                $mensa->location = \App\Models\MensaSetting::value('default_location', '');
                $mensa->max_users = config('mensa.default.max_users');
                $mensa->price = config('mensa.default.price');
                $mensa->date = Carbon::today()->setTimeFromTimeString(config('mensa.default.start_time'));
                $mensa->closing_time = Carbon::today()->setTimeFromTimeString(config('mensa.default.closing_time'));
            }
        } catch (ModelNotFoundException $e) {
            return redirect(route('home'))->with('error', 'Mensa niet gevonden.');
        }

        if ($mensa->closed) {
            return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))
                ->with('error', 'Deze mensa is al gesloten!');
        }

        if ($request->isMethod('get')) {
            return view('mensae.editmensa', compact('mensa'));
        }

        $rules = [
            'max_users' => 'required|integer|between:1,999|min:' . $mensa->users()->count(),
            'price.0.price' => 'required|numeric|between:0,99',
        ];

        if ($isAdmin) {
            $rules += [
                'title' => 'required|max:191',
                'food_options' => 'nullable|string|max:5000',
                'location' => 'nullable|string|max:191',
                'all_day' => 'sometimes|boolean',
                'date' => 'required|date',
                'closing_time' => 'required|date|before:date',
                'price.*.description' => 'nullable|max:191',
                'price.*.price' => 'nullable|numeric|between:0,99',
                'price.*.id' => 'nullable|exists:mensa_extra_options,id',
                'menu.*.id' => 'nullable|exists:menu_items,id',
                'menu.*.order' => 'nullable|numeric',
                'menu.*.text' => 'nullable|max:191',
            ];
        }

        $request->validate($rules);

        $beforeMensa = $mensa->exists ? ['title' => $mensa->title, 'date' => $mensa->date, 'closing_time' => $mensa->closing_time, 'max_users' => $mensa->max_users, 'price' => $mensa->price, 'food_options' => $mensa->food_options, 'location' => $mensa->location, 'all_day' => $mensa->all_day, 'all_day' => $mensa->all_day] : [];
        $oldPrice = (float) $mensa->price;
        $newPrice = (float) $request->input('price.0.price');
        $notify = $oldPrice !== $newPrice;

        if ($isAdmin) {
            $mensa->title = $request->input('title');
            $mensa->food_options = $request->input('food_options');
            $mensa->location = $request->input('location');
            $mensa->all_day = $request->boolean('all_day');
            $mensa->date = Carbon::parse($request->input('date'));
            $mensa->closing_time = Carbon::parse($request->input('closing_time'));

            if ($mensa->id === null) {
                $count = Mensa::whereBetween('date', [
                    Carbon::parse($request->input('date'))->startOfDay(),
                    Carbon::parse($request->input('date'))->endOfDay(),
                ])->count();

                if ($count > 0) {
                    return redirect(route('home'))->with('error', 'Er bestaat al een mensa op die dag!');
                }
            }
        }

        // Operators may change this dinner's price and capacity. They cannot
        // change the default values, menu, title, date, or closing time.
        $mensa->price = $newPrice;
        $mensa->max_users = (int) $request->input('max_users');
        $mensa->save();

        $this->log($mensa, 'Mensa gewijzigd');
        \App\Support\Audit::record($beforeMensa === [] ? 'mensa.created' : 'mensa.updated', $mensa, $beforeMensa, [
            'title' => $mensa->title, 'date' => $mensa->date, 'closing_time' => $mensa->closing_time,
            'max_users' => $mensa->max_users, 'price' => $mensa->price,
            'food_options' => $mensa->food_options, 'location' => $mensa->location,
        ]);

        if ($isAdmin) {
            $syncIds = [];
            $prices = $request->input('price', []);

            foreach (array_slice($prices, 1) as $priceData) {
                if (empty($priceData['description'])) {
                    continue;
                }

                if (!empty($priceData['id'])) {
                    $mensaPrice = $mensa->extraOptions()->findOrFail($priceData['id']);
                } else {
                    $mensaPrice = new MensaExtraOption();
                }

                if ((float) $mensaPrice->price !== (float) $priceData['price']) {
                    $notify = true;
                }

                $mensaPrice->description = $priceData['description'];
                $mensaPrice->price = $priceData['price'];
                $mensaPrice->mensa()->associate($mensa);
                $mensaPrice->save();
                $syncIds[] = $mensaPrice->id;
            }

            $mensa->extraOptions()->whereNotIn('id', $syncIds)->delete();

            $menuSyncIds = [];
            foreach ($request->input('menu', []) as $menuData) {
                if (empty($menuData['text'])) {
                    continue;
                }

                if (!empty($menuData['id'])) {
                    $menuItem = $mensa->menuItems()->findOrFail($menuData['id']);
                } else {
                    $menuItem = new MenuItem();
                }

                $menuItem->text = $menuData['text'];
                $menuItem->order = $menuData['order'] ?? 0;
                $menuItem->mensa()->associate($mensa);
                $menuItem->save();
                $menuSyncIds[] = $menuItem->id;
            }

            $mensa->menuItems()->whereNotIn('id', $menuSyncIds)->delete();
        }

        if ($notify) {
            foreach ($mensa->users as $mensaUser) {
                if ($mensaUser->user->email) {
                    Mail::to($mensaUser->user)->send(new MensaPriceChanged($mensaUser));
                }
            }
        }

        return redirect(route('mensa.overview', ['mensaId' => $mensa->id]))
            ->with('info', 'Mensa aangemaakt/gewijzigd!');
    }


    /**
     * Submit a request to cook for a publicly identified Mensa.
     */
    public function requestCook(Request $request, string $publicId, MensaCookService $cookService)
    {
        $mensa = Mensa::query()->where('public_id', $publicId)->firstOrFail();
        $cookService->request($mensa, $request->user());

        return back()->with('info', 'Your cook request was sent for approval.');
    }

    /**
     * Display or update the cook's menu and description.
     */
    public function editAsCook(Request $request, int $mensaId, MensaCookService $cookService)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $cookService->assertCookCanEdit($mensa, (int) $request->user()->id);

        if ($request->isMethod('get')) {
            return view('mensae.cook-edit', compact('mensa'));
        }

        $validated = $request->validate([
            'title' => 'required|string|max:191',
            'description' => 'nullable|string|max:5000',
            'menu' => 'sometimes|array',
            'menu.*' => 'nullable|string|max:191',
        ]);

        $cookService->updateDetails($mensa, $validated);

        return redirect()->route('mensa.overview', ['mensaId' => $mensa->id])
            ->with('info', 'Mensa details updated.');
    }

    /**
     * Confirm cook details and lock further cook edits.
     */
    public function confirmCook(Request $request, int $mensaId, MensaCookService $cookService)
    {
        $mensa = Mensa::findOrFail($mensaId);
        $cookService->confirm($mensa, (int) $request->user()->id);

        return back()->with('info', 'Cook details confirmed. Further editing is locked.');
    }
}\n
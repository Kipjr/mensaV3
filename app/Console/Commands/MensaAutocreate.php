<?php

namespace App\Console\Commands;

use App\Models\Mensa;
use Carbon\Carbon;
use Illuminate\Console\Command;

class MensaAutocreate extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mensa:autocreate';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Autocreate a new mensa in three weeks if none exist yet';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        // The scheduler runs this once per week and creates the dinner three weeks ahead.
        $count = Mensa::whereBetween('date', [Carbon::today()->addWeeks(3), Carbon::today()->addWeeks(3)->addDay()])->count();
        if($count < 1){
            $this->info('No mensas found three weeks from now, creating...');
            $mensa = new Mensa();
            $mensa->title = config('mensa.default.name');
            $mensa->food_options = \App\Models\MensaSetting::value('default_food_options', '');
            $mensa->location = \App\Models\MensaSetting::value('default_location', '');
            $mensa->max_users = config('mensa.default.max_users');
            $mensa->price = config('mensa.default.price');
            $mensa->date = Carbon::today()->addWeeks(3)->setTimeFromTimeString(config('mensa.default.start_time'));
            $mensa->closing_time = Carbon::today()->addWeeks(3)->setTimeFromTimeString(config('mensa.default.closing_time'));
            $mensa->save();
            \App\Support\Audit::record('mensa.created.automatically', $mensa, [], [
                'title' => $mensa->title,
                'date' => $mensa->date?->toISOString(),
                'food_options' => $mensa->food_options,
                'location' => $mensa->location,
            ]);
            $this->info('Created a new mensa using the default values');
        } else {
            $this->info('Already found an existing mensa in three weeks, all good!');
        }
    }
}

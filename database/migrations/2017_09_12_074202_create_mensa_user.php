<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateMensaUser extends Migration
{
    public function up()
    {
        Schema::create('mensa_users', function (Blueprint $table) {
            $table->increments('id');
            $table->foreignUuid('user_id')->constrained('users');
            $table->integer('mensa_id')->unsigned()->index();
            $table->boolean('cooks');
            $table->boolean('dishwasher');
            $table->boolean('is_intro');
            $table->string('allergies')->nullable();
            $table->string('wishes')->nullable();
            $table->boolean('confirmed')->default(false);
            $table->boolean('paid')->default(false);
            $table->timestamps();

            $table->foreign('mensa_id')->references('id')->on('mensas');
        });
    }

    public function down()
    {
        Schema::dropIfExists('mensa_users');
    }
}

<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateLogsTable extends Migration
{
    public function up()
    {
        Schema::create('logs', function (Blueprint $table) {
            $table->increments('id');
            $table->timestamps();
            $table->integer('mensa_id')->unsigned();
            $table->foreignUuid('user_id')->nullable()->constrained('users');
            $table->string('description');

            $table->foreign('mensa_id')->references('id')->on('mensas');
        });
    }

    public function down()
    {
        Schema::dropIfExists('logs');
    }
}

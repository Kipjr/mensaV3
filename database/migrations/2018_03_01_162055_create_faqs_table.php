<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateFaqsTable extends Migration
{
    public function up()
    {
        Schema::create('faqs', function (Blueprint $table) {
            $table->increments('id');
            $table->string('question');
            $table->longText('answer');
            $table->uuid('last_edited_by');
            $table->timestamps();

            $table->foreign('last_edited_by')->references('id')->on('users');
        });
    }

    public function down()
    {
        Schema::dropIfExists('faqs');
    }
}

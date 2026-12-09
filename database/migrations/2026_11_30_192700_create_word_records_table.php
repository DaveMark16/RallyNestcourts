<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateWordRecordsTable extends Migration
{
    public function up()
    {
        Schema::create('word_records', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();      // first line of the doc
            $table->string('author')->nullable();     // second line (optional)
            $table->json('payload')->nullable();      // everything else as JSON
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('word_records');
    }
}
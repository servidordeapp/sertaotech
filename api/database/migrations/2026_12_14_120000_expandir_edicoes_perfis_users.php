<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // `ano` continua único até a contração; `slug` entra nulável e é preenchido com o ano.
        Schema::table('edicoes', function (Blueprint $table): void {
            $table->foreignId('evento_id')->nullable()->constrained('eventos')->restrictOnDelete();
            $table->string('slug', 60)->nullable();
            $table->string('nome', 120)->nullable();
            $table->unsignedSmallInteger('numero')->nullable();
            $table->date('inicio')->nullable();
            $table->date('fim')->nullable();
            $table->string('local')->nullable();
            $table->string('cidade', 80)->nullable();
            $table->string('uf', 2)->nullable();
            $table->string('fuso', 40)->nullable();
            $table->unsignedInteger('capacidade')->nullable();
            $table->string('situacao', 12)->nullable();
        });

        Schema::table('perfis', function (Blueprint $table): void {
            $table->boolean('eh_admin')->default(false);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->boolean('superadmin')->default(false);
        });

        Schema::table('auditorias', function (Blueprint $table): void {
            $table->boolean('via_plataforma')->default(false);
        });

        Schema::table('emails_enviados', function (Blueprint $table): void {
            $table->foreignId('edicao_id')->nullable()->constrained('edicoes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('emails_enviados', function (Blueprint $table): void {
            $table->dropForeign(['edicao_id']);
            $table->dropColumn('edicao_id');
        });

        Schema::table('auditorias', fn (Blueprint $table) => $table->dropColumn('via_plataforma'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('superadmin'));
        Schema::table('perfis', fn (Blueprint $table) => $table->dropColumn('eh_admin'));

        Schema::table('edicoes', function (Blueprint $table): void {
            $table->dropForeign(['evento_id']);
            $table->dropColumn(['evento_id', 'slug', 'nome', 'numero', 'inicio', 'fim', 'local', 'cidade', 'uf', 'fuso', 'capacidade', 'situacao']);
        });
    }
};

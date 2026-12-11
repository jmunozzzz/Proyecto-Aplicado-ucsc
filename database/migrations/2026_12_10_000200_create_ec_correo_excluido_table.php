<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Supresión (Ley 21.719) y resultados de Evolución Consciente.
 *
 * La planilla de Google es la fuente de los resultados y App NM no escribe en ella: si se anonimiza
 * a una persona, sus filas volverían en la siguiente sincronización. ec_correo_excluido guarda solo
 * un HMAC del correo (nunca el correo) para que la sincronización no las vuelva a copiar, y
 * ec_sincronizacion registra cuántas filas se omitieron y sus IDs, para avisar que hay que borrarlas
 * también en la planilla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ec_correo_excluido', function (Blueprint $table) {
            $table->bigInteger('id', true);
            $table->char('correo_hash', 64);                     // HMAC-SHA256 del correo normalizado
            $table->string('motivo', 40)->default('anonimizacion');
            $table->bigInteger('persona_id')->nullable();         // persona anonimizada (sin datos)
            $table->dateTime('creado_en', 6)->useCurrent();

            $table->unique('correo_hash', 'ec_correo_excluido_hash_unique');
        });

        Schema::table('ec_sincronizacion', function (Blueprint $table) {
            $table->unsignedInteger('excluidos')->default(0)->after('sin_vincular');
            $table->json('excluidos_ids')->nullable()->after('excluidos'); // [EC-0007, LID-0002]: borrar en la planilla
        });
    }

    public function down(): void
    {
        Schema::table('ec_sincronizacion', function (Blueprint $table) {
            $table->dropColumn(['excluidos', 'excluidos_ids']);
        });
        Schema::dropIfExists('ec_correo_excluido');
    }
};

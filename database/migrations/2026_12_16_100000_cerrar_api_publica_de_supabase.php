<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Seguridad (aviso de Supabase "rls_disabled_in_public" / "sensitive_columns_exposed").
 *
 * Supabase publica una API web (PostgREST) sobre el esquema public para los roles
 * "anon" y "authenticated". El CRM no la usa: Laravel se conecta directo como
 * "postgres", que se salta RLS. Por eso se activa RLS sin políticas (nadie de la
 * API web puede leer ni escribir) y se quitan los permisos de esos roles, también
 * para las tablas que se creen más adelante.
 */
return new class () extends Migration {
    private const ROLES_API = ['anon', 'authenticated'];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tablas() as $tabla) {
            DB::statement("alter table public.\"{$tabla}\" enable row level security");
        }

        foreach ($this->rolesApi() as $rol) {
            DB::statement("revoke all on all tables in schema public from {$rol}");
            DB::statement("revoke all on all sequences in schema public from {$rol}");
            DB::statement("revoke all on all functions in schema public from {$rol}");
            DB::statement("alter default privileges in schema public revoke all on tables from {$rol}");
            DB::statement("alter default privileges in schema public revoke all on sequences from {$rol}");
            DB::statement("alter default privileges in schema public revoke all on functions from {$rol}");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->tablas() as $tabla) {
            DB::statement("alter table public.\"{$tabla}\" disable row level security");
        }
    }

    /** @return list<string> */
    private function tablas(): array
    {
        return array_column(DB::select(
            "select c.relname from pg_class c join pg_namespace n on n.oid = c.relnamespace
             where n.nspname = 'public' and c.relkind in ('r', 'p')"
        ), 'relname');
    }

    /** Roles de la API web de Supabase (no existen en un PostgreSQL normal, p. ej. en CI). */
    private function rolesApi(): array
    {
        $existentes = array_column(DB::select('select rolname from pg_roles'), 'rolname');

        return array_values(array_intersect(self::ROLES_API, $existentes));
    }
};

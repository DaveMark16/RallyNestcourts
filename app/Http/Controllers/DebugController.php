<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use PDOException;

class DebugController extends Controller
{
    /**
     * Test the Supabase PostgreSQL connection.
     *
     * @return JsonResponse
     */
    public function supabasePing(): JsonResponse
    {
        try {
            // Run a tiny harmless query on the default "pgsql" connection.
            $result = DB::connection('pgsql')->selectOne('SELECT 1 AS test');

            return response()->json([
                'ok'      => true,
                'message' => 'Connected to Supabase PostgreSQL',
                'test'    => $result->test,
            ]);
        } catch (PDOException $e) {
            return response()->json([
                'ok'    => false,
                'error' => $e->getMessage(),
            ], 500);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'    => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }
}
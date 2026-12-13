<?php

namespace App\Domains\Logboek;

use App\Domains\Settings\Settings;
use App\Models\User;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Debug mode (setting `debugMode`, Beheer > Instellingen > Foutopsporing), as in the old app: when it is on and the
 * signed-in user has the right `beheer`, an error answer (400 and up) that came from an exception gets a `debug`
 * block (cause, database code, place in app/, the app frames of the call chain) and the header `X-Aquatech-Debug`.
 * Everything goes through AppLog::clean, so no secrets, e-mail addresses or IBANs; a database error never shows its
 * message, because that holds the SQL with the filled-in values.
 */
final class AddDebugDetails
{
    private const MAX_FRAMES = 12;

    public function __construct(private readonly Settings $settings) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse || $response->getStatusCode() < 400 || $response->exception === null) {
            return $response;
        }
        $user = $request->user();
        if (! $user instanceof User || ! $user->hasRight('beheer') || ! $this->settings->bool('debugMode')) {
            return $response;
        }

        $data = $response->getData(true);
        if (! is_array($data)) {
            return $response;
        }
        $data['debug'] = self::details($response->exception);
        $response->setData($data);
        $response->headers->set('X-Aquatech-Debug', '1');

        return $response;
    }

    /**
     * The cleaned details of an error and its causes.
     *
     * @return array{cause: string, databaseCode: string|null, place: string|null, trace: list<string>, previous: list<string>}
     */
    public static function details(Throwable $error): array
    {
        $previous = [];
        for ($cause = $error->getPrevious(); $cause !== null && count($previous) < 3; $cause = $cause->getPrevious()) {
            $previous[] = AppLog::clean(AppLog::describe($cause));
        }

        return [
            'cause' => AppLog::clean(AppLog::describe($error)),
            'databaseCode' => $error instanceof QueryException ? (string) $error->getCode() : null,
            'place' => self::place($error->getFile(), $error->getLine()),
            'trace' => self::frames($error),
            'previous' => $previous,
        ];
    }

    /**
     * The frames of the call chain that lie in the app's own code, as `app/...:line function`.
     *
     * @return list<string>
     */
    private static function frames(Throwable $error): array
    {
        $frames = [];
        foreach ($error->getTrace() as $frame) {
            $place = self::place($frame['file'] ?? '', $frame['line'] ?? 0);
            if ($place === null) {
                continue;
            }
            $function = isset($frame['class']) ? class_basename($frame['class']).'::'.$frame['function'] : $frame['function'];
            $frames[] = $place.' '.$function;
            if (count($frames) >= self::MAX_FRAMES) {
                break;
            }
        }

        return $frames;
    }

    /** A file in the app's own code as a path from the project root, or null for vendor and framework code. */
    private static function place(string $file, int $line): ?string
    {
        $root = base_path().DIRECTORY_SEPARATOR;
        if ($file === '' || ! str_starts_with($file, $root) || str_starts_with($file, $root.'vendor'.DIRECTORY_SEPARATOR)) {
            return null;
        }

        return substr($file, strlen($root)).':'.$line;
    }
}

<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Gathering;
use App\Models\Reunion;

class HomeController extends Controller
{
    /**
     * Show the application landing page.
     */
    public function index()
    {
        return view('welcome');
    }

    /**
     * Resolve slug to Reunion
     */
    public function resolveSlug($slug)
    {
        $reunion = Reunion::where('slug', $slug)->first();
        if ($reunion) {
            return app(ReunionController::class)->show($reunion, request());
        }

        // Link ngắn cho thiệp hội ngộ/sự kiện (in lên QR): /{slug} → /hoi-ngo/{slug}.
        $gathering = Gathering::query()
            ->where('slug', $slug)
            ->where('status', 'published')
            ->where('is_active', true)
            ->first();

        if ($gathering) {
            return redirect()->route('gathering.show', ['gathering' => $gathering->slug]);
        }

        abort(404);
    }
}

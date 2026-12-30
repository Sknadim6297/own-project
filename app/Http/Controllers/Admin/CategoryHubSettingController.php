<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\YuktiOneSetting;
use App\Services\CategoryEnquiryWhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class CategoryHubSettingController extends Controller
{
    public function edit(CategoryEnquiryWhatsApp $whatsapp)
    {
        if (! Schema::hasTable('yuktione_settings')) {
            abort(503, 'Category hub settings are not installed yet. Run migrations.');
        }

        return view('admin.category-hub.settings', [
            'whatsappNumber' => $whatsapp->displayNumber(),
            'whatsappMessage' => $whatsapp->messageTemplate(),
        ]);
    }

    public function update(Request $request, CategoryEnquiryWhatsApp $whatsapp)
    {
        if (! Schema::hasTable('yuktione_settings')) {
            abort(503, 'Category hub settings are not installed yet. Run migrations.');
        }

        $data = $request->validate([
            'whatsapp_number' => ['required', 'string', 'max:40'],
            'whatsapp_message' => ['required', 'string', 'max:2000'],
        ]);

        $normalized = CategoryEnquiryWhatsApp::normalizeWaMeNumber($data['whatsapp_number']);

        if (strlen($normalized) < 10 || strlen($normalized) > 15) {
            return back()
                ->withInput()
                ->withErrors([
                    'whatsapp_number' => 'Enter a valid WhatsApp number (10 digits or full international format).',
                ]);
        }

        if (! str_contains($data['whatsapp_message'], '%s')) {
            return back()
                ->withInput()
                ->withErrors([
                    'whatsapp_message' => 'The message must include %s where the category name is inserted.',
                ]);
        }

        YuktiOneSetting::putValue(CategoryEnquiryWhatsApp::SETTING_NUMBER, $normalized);
        YuktiOneSetting::putValue(CategoryEnquiryWhatsApp::SETTING_MESSAGE, trim($data['whatsapp_message']));

        return redirect()
            ->route('admin.category-hub.settings.edit')
            ->with('status', 'All Categories WhatsApp settings saved.');
    }
}
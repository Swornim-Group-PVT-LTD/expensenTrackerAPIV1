<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EmailTemplateCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class EmailTemplateController extends Controller
{
    private function authorizeSuperadmin(Request $request): void
    {
        abort_unless($request->user()->access_role === User::ROLE_SUPERADMIN, 403);
    }

    public function index(Request $request)
    {
        $this->authorizeSuperadmin($request);
        $templates = [];
        foreach (EmailTemplateCatalog::templates() as $key => $template) {
            $templates[] = ['key' => $key] + $template;
        }
        return response()->json(['data' => $templates]);
    }

    public function show(Request $request, string $key)
    {
        $this->authorizeSuperadmin($request);
        $templates = EmailTemplateCatalog::templates();
        abort_unless(isset($templates[$key]), 404);
        $data = ['key' => $key] + $templates[$key];
        $data['html'] = view("emails.$key", EmailTemplateCatalog::sampleData($key))->render();
        if ($key === 'invoice') {
            $data += EmailTemplateCatalog::invoiceSettings();
        }
        return response()->json(['data' => $data]);
    }

    public function updateInvoice(Request $request)
    {
        $this->authorizeSuperadmin($request);
        $validated = $request->validate([
            'subject_template' => ['required', 'string', 'max:150', 'regex:/^[^\r\n]+$/u'],
            'intro' => ['required', 'string', 'max:1000'],
        ]);
        DB::table('email_template_settings')->upsert([
            ['template_key' => 'invoice', 'subject_template' => $validated['subject_template'],
             'intro' => $validated['intro'], 'updated_at' => now()],
        ], ['template_key'], ['subject_template', 'intro', 'updated_at']);
        return $this->show($request, 'invoice');
    }
}

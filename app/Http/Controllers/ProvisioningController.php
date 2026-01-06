<?php

namespace App\Http\Controllers;

use App\Models\ProvisioningRequest;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ProvisioningController extends Controller
{
    public function index(Request $request)
    {
        $requests = $request->user()->provisioningRequests()
            ->with('applicationConfig')
            ->latest()
            ->paginate(10);

        return Inertia::render('Provisioning/Index', [
            'requests' => $requests,
        ]);
    }

    public function show(Request $request, string $id)
    {
        $provisioningRequest = $request->user()->provisioningRequests()
            ->with(['applicationConfig', 'generatedCredentials', 'auditLogs'])
            ->findOrFail($id);
            
        // Note: You would typically use a Resource class to control data exposure
        return Inertia::render('Provisioning/Show', [
            'provisioningRequest' => $provisioningRequest,
        ]);
    }

    public function status(Request $request, string $id)
    {
        $provisioningRequest = $request->user()->provisioningRequests()->findOrFail($id);

        return response()->json([
            'id' => $provisioningRequest->id,
            'status' => $provisioningRequest->status,
            'progress' => $provisioningRequest->getProgress(),
            'duration' => $provisioningRequest->getDuration(),
        ]);
    }
    
    public function downloadCredentials(Request $request, string $id)
    {
        // This is a very basic implementation.
        // For production, consider a more secure, one-time access method.
        $provisioningRequest = $request->user()->provisioningRequests()
            ->with('generatedCredentials')
            ->findOrFail($id);
            
        if (!$provisioningRequest->isComplete()) {
            abort(403, 'Credentials are not available until provisioning is complete.');
        }

        // In a real app, you might generate a PDF here using a package like Browsershot or DomPDF.
        $content = "Credentials for domain: {" . $provisioningRequest->applicationConfig->domain . "}\n\n";
        foreach($provisioningRequest->generatedCredentials as $cred) {
            $content .= "Type: " . e($cred->credential_type) . "\n";
            $content .= "Username: " . e($cred->getUsername()) . "\n";
            $content .= "Password: " . e($cred->getPassword()) . "\n\n";
        }
        $content .= "\nNOTE: This information is confidential. Please store it securely and delete this file.";

        return response($content)
            ->header('Content-Type', 'text/plain')
            ->header('Content-Disposition', 'attachment; filename="credentials-" . $provisioningRequest->applicationConfig->domain . ".txt"');
    }
}

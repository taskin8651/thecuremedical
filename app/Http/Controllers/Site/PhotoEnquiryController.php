<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\PrescriptionEnquiry;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Throwable;

class PhotoEnquiryController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        abort_unless(feature('prescriptions'), 404);

        $returnTo = route('site.home').'#photo-enquiry';
        if (filled($request->input('company_website'))) {
            return redirect($returnTo);
        }

        $mimeTypes = ['image/jpeg', 'image/png', 'image/webp'];
        if ($request->input('upload_type') === 'prescription') {
            $mimeTypes[] = 'application/pdf';
        }

        $formFields = ['upload_type', 'phone', 'location_area'];
        $oldInput = array_filter($request->only($formFields), 'is_string');
        $input = $request->only([...$formFields, 'attachment', 'latitude', 'longitude']);
        if (is_string($input['phone'] ?? null)) {
            $input['phone'] = str_replace([' ', '(', ')', '-'], '', $input['phone']);
        }

        $validator = Validator::make($input, [
            'upload_type' => ['required', Rule::in(array_keys(PrescriptionEnquiry::UPLOAD_TYPES))],
            'attachment' => ['bail', 'required', 'file', 'max:8192', 'mimetypes:'.implode(',', $mimeTypes)],
            'phone' => ['required', 'string', 'regex:/^\+?[0-9]{10,15}$/D'],
            'location_area' => ['nullable', 'string', 'max:200'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'decimal:0,6', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'decimal:0,6', 'between:-180,180'],
        ], [
            'attachment.mimetypes' => 'Choose a JPG, PNG or WebP photo. PDF is also accepted for prescriptions.',
            'attachment.max' => 'Choose a file that is 8 MB or smaller.',
            'phone.regex' => 'Enter a valid phone number with 10 to 15 digits.',
        ]);

        if ($validator->fails()) {
            return redirect($returnTo)->withErrors($validator, 'photoEnquiry')
                ->withInput($oldInput);
        }

        $data = $validator->validated();
        $customer = $request->user('customer');
        $customer = $customer?->status === 'active' ? $customer : null;
        $file = $data['attachment'];
        $media = null;

        try {
            $enquiry = DB::transaction(function () use ($data, $customer, $file, &$media) {
                $enquiry = PrescriptionEnquiry::query()->create([
                    'upload_type' => $data['upload_type'],
                    'customer_id' => $customer?->id,
                    'name' => $customer?->name ?? 'Guest customer',
                    'phone' => $data['phone'],
                    'email' => $customer?->email,
                    'location_area' => $data['location_area'] ?? null,
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'status' => 'received',
                ]);

                $media = $enquiry->addMedia($file)->preservingOriginal()->usingName('Customer upload')
                    ->usingFileName(Str::uuid().'.'.$file->extension())->toMediaCollection('attachments');

                return $enquiry;
            });
        } catch (Throwable $e) {
            if ($media) {
                app(Filesystem::class)->removeAllFiles($media);
            }
            Log::error('Photo enquiry could not be saved.', ['exception_type' => $e::class]);

            return redirect($returnTo)->withErrors(['attachment' => 'We could not save your upload. Please choose the file again and retry.'], 'photoEnquiry')
                ->withInput($oldInput);
        }

        Notifier::toPermission('prescriptions.view', 'New customer upload', $enquiry->reference, route('admin.prescriptions.show', $enquiry), 'bi-file-earmark-medical');

        return redirect($returnTo)->with('photo_enquiry_reference', $enquiry->reference);
    }
}

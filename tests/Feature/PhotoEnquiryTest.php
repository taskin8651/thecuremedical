<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PrescriptionEnquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Concerns\Helpers;
use Tests\TestCase;

class PhotoEnquiryTest extends TestCase
{
    use RefreshDatabase, Helpers;

    public function test_upload_form_and_endpoint_follow_the_existing_prescriptions_setting(): void
    {
        $this->get('/')->assertOk()->assertSee('Contact pharmacy')->assertDontSee('id="photo-enquiry-form"', false);
        $this->post(route('site.photo-enquiry'))->assertNotFound();

        $this->enable('prescriptions');

        $this->get('/')->assertOk()->assertSee('id="photo-enquiry-dialog"', false)->assertSee('Add location')
            ->assertSee('Take photo')->assertSee('capture="environment"', false)
            ->assertDontSee('name="name"', false)->assertDontSee('name="location_area"', false);
    }

    public function test_guest_photo_and_location_reach_authorised_staff(): void
    {
        $this->enable('prescriptions');
        Storage::fake('local');

        $response = $this->post(route('site.photo-enquiry'), [
            'upload_type' => 'skin',
            'attachment' => UploadedFile::fake()->image('private-original-name.jpg'),
            'phone' => '+91 98765 43210',
            'latitude' => '25.198200',
            'longitude' => '85.513200',
        ]);

        $enquiry = PrescriptionEnquiry::query()->firstOrFail();
        $response->assertRedirect(route('site.home').'#photo-enquiry')->assertSessionHas('photo_enquiry_reference', $enquiry->reference);
        $this->get(route('site.home'))->assertOk()->assertSee($enquiry->reference)
            ->assertSee('Copy reference')->assertSee('take a screenshot before closing');
        $this->assertNull($enquiry->customer_id);
        $this->assertSame('Guest customer', $enquiry->name);
        $this->assertNull($enquiry->verified_by);
        $this->assertSame('received', $enquiry->status);
        $this->assertSame('+919876543210', $enquiry->phone);
        $this->assertEquals(25.1982, $enquiry->latitude);
        $this->assertEquals(85.5132, $enquiry->longitude);

        $media = $enquiry->getFirstMedia('attachments');
        $this->assertSame('local', $media->disk);
        $this->assertNotSame('private-original-name.jpg', $media->file_name);
        Storage::disk('local')->assertExists($media->getPathRelativeToRoot());

        $fileUrl = route('admin.prescriptions.files.preview', [$enquiry, $media]);
        $this->get($fileUrl)->assertRedirect(route('login'));
        $this->actingAs($this->staff('Support Staff'))->get($fileUrl)->assertForbidden();
        $this->actingAs($this->staff('Pharmacist'))->get($fileUrl)->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg')->assertHeader('Content-Disposition', 'inline');
        $otherEnquiry = PrescriptionEnquiry::query()->create(['name' => 'Other customer']);
        $this->get(route('admin.prescriptions.files.preview', [$otherEnquiry, $media]))->assertNotFound();
        $this->get(route('admin.prescriptions.show', $enquiry))->assertOk()
            ->assertSee('Skin or wound photo')->assertSee('Open shared location in Google Maps')
            ->assertSee($fileUrl)->assertDontSee(route('admin.prescriptions.download', [$enquiry, $media]));
        $this->assertDatabaseHas('activity_logs', ['action' => 'viewed', 'description' => "Prescription {$enquiry->reference} image previewed"]);

        $statusUrl = route('admin.prescriptions.update', $enquiry);
        $this->put($statusUrl, ['status' => 'under_review'])->assertSessionHas('success');
        $this->put($statusUrl, ['status' => 'verified'])->assertSessionHas('error');
        $this->put($statusUrl, ['status' => 'completed'])->assertSessionHas('success');
    }

    public function test_customer_details_are_prefilled_and_account_is_linked(): void
    {
        $this->enable('prescriptions');
        Storage::fake('local');
        $customer = Customer::query()->create(['name' => 'Signed In Customer', 'phone' => '9876543210', 'email' => 'customer@example.test', 'status' => 'active']);
        $this->actingAs($customer, 'customer');
        $this->app['auth']->shouldUse('web');

        $this->get('/')->assertOk()->assertSee('value="9876543210"', false);
        $this->post(route('site.photo-enquiry'), [
            'upload_type' => 'prescription',
            'attachment' => UploadedFile::fake()->createWithContent('prescription.pdf', "%PDF-1.4\n"),
            'phone' => $customer->phone,
            'location_area' => 'Khasganj',
        ])->assertSessionHas('photo_enquiry_reference');

        $this->assertDatabaseHas('prescription_enquiries', [
            'customer_id' => $customer->id, 'name' => $customer->name, 'email' => $customer->email, 'upload_type' => 'prescription',
            'location_area' => 'Khasganj', 'latitude' => null, 'longitude' => null,
        ]);

        $enquiry = PrescriptionEnquiry::query()->firstOrFail();
        $media = $enquiry->getFirstMedia('attachments');
        $downloadUrl = route('admin.prescriptions.download', [$enquiry, $media]);
        $this->actingAs($this->staff('Pharmacist'))->get(route('admin.prescriptions.show', $enquiry))
            ->assertOk()->assertSee($downloadUrl);
        $this->get($downloadUrl)->assertDownload();
        $this->get(route('admin.prescriptions.files.preview', [$enquiry, $media]))->assertNotFound();
    }

    public function test_invalid_file_and_partial_location_are_rejected(): void
    {
        $this->enable('prescriptions');

        $this->post(route('site.photo-enquiry'), [
            'upload_type' => 'tablet',
            'phone' => '12345',
            'attachment' => UploadedFile::fake()->createWithContent('prescription.pdf', "%PDF-1.4\n"),
            'latitude' => '25',
        ])->assertRedirect(route('site.home').'#photo-enquiry')
            ->assertSessionHasErrors(['phone', 'attachment', 'longitude'], null, 'photoEnquiry');

        $this->assertDatabaseCount('prescription_enquiries', 0);
    }
}

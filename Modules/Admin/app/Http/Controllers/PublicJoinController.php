<?php

namespace Modules\Admin\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\Contractor;
use Modules\Admin\Models\ContractorCampaign;
use Modules\Admin\Models\ContractorDocument;
use Modules\Admin\Models\ServiceCategory;
use Modules\Admin\Support\ContractorNotifier;
use Modules\Admin\Support\ContractorRules;
use Modules\Admin\Support\ContractorVerificationRules;

/**
 * Public (no login): the page a QR code or advert opens, where a company or an individual applies.
 * Applications are always saved as "pending" until an admin approves them.
 */
class PublicJoinController extends Controller
{
    use ContractorRules;
    use ContractorVerificationRules;

    /** Categories and countries for the form. Also counts a scan when a QR code is used. */
    public function options(Request $request): JsonResponse
    {
        $request->validate(['ref' => ['sometimes', 'nullable', 'string', 'max:24', 'alpha_dash']]);

        $campaign = null;
        if ($code = $request->query('ref')) {
            $campaign = ContractorCampaign::where('code', $code)->where('is_active', true)->first();
            $campaign?->increment('scans');
        }

        return response()->json(['data' => [
            'categories' => ServiceCategory::where('is_active', true)->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'name', 'icon', 'description'])
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'icon' => $c->icon, 'description' => $c->description])->values(),
            'countries' => collect(Contractor::COUNTRIES)->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values(),
            'ref_valid' => $campaign !== null,
        ]]);
    }

    public function apply(Request $request): JsonResponse
    {
        // Bots fill every field. A real person never sees this one.
        if (filled($request->input('website'))) {
            return response()->json(['message' => 'Thanks. We will be in touch.', 'data' => []], 201);
        }

        // "+" keeps the left-hand rule when a key appears twice, so the required versions below win
        // over the optional ones in verificationRules().
        $data = $request->validate($this->contractorRules() + [
            'ref' => ['sometimes', 'nullable', 'string', 'max:24', 'alpha_dash'],
            'agreed' => ['accepted'],
            'documents' => ['required', 'array', 'max:5'],
            'documents.*.kind' => ['required', Rule::in(ContractorDocument::KINDS)],
            'documents.*.file' => ['required', 'file', 'max:5120'],
            'id_type' => ['required', Rule::in(Contractor::ID_TYPES)],
            'work_eligibility' => [
                'nullable',
                Rule::requiredIf(fn () => $request->input('type') === 'individual' && $request->input('country') === 'CA'),
                Rule::in(Contractor::WORK_ELIGIBILITY),
            ],
            'background_consent' => ['accepted'],
            'tax_ack' => ['accepted'],
        ] + $this->verificationRules(), [
            'agreed.accepted' => 'Please confirm the details are correct.',
            'background_consent.accepted' => 'You need to agree to a background check.',
            'tax_ack.accepted' => 'Please confirm you are responsible for your own taxes.',
            'id_type.required' => 'Choose a government-approved ID.',
            'documents.required' => 'Upload your government-approved ID.',
            'documents.*.file.max' => 'Each file must be 5 MB or smaller.',
            'email.unique' => 'An application with this email already exists.',
        ]);

        // Each file is checked by its kind: a CV is a PDF or Word file, the rest are scans or photos.
        foreach ((array) $request->input('documents', []) as $i => $row) {
            $kind = $row['kind'] ?? null;
            $request->validate(
                ["documents.$i.file" => ['mimes:' . ContractorDocument::mimesFor($kind)]],
                ["documents.$i.file.mimes" => $kind === 'cv' ? 'Use a PDF, DOC or DOCX file for the CV.' : 'Use JPG, PNG or PDF files.']
            );
        }

        $data = $this->cleanContractorData($data);

        if ($data['type'] !== 'individual' || $data['country'] !== 'CA') {
            $data['work_eligibility'] = null;
        }

        if (! $this->postalCodeIsValid($data['country'], $data['postal_code'])) {
            throw ValidationException::withMessages(['postal_code' => 'Enter a valid postal or ZIP code for the country.']);
        }
        // A government-approved ID is needed from everyone (the owner's, for a company).
        if (! collect($request->input('documents', []))->contains(fn ($d) => ($d['kind'] ?? null) === 'id')) {
            throw ValidationException::withMessages(['documents' => 'Upload your government-approved ID.']);
        }

        // Individuals also need a CV (a company is not asked for one).
        if (($data['type'] ?? null) === 'individual'
            && ! collect($request->input('documents', []))->contains(fn ($d) => ($d['kind'] ?? null) === 'cv')) {
            throw ValidationException::withMessages(['documents' => 'Upload your CV.']);
        }

        if (($data['type'] ?? null) === 'individual' && empty($data['shifts'])) {
            throw ValidationException::withMessages(['shifts' => 'Choose at least one shift.']);
        }

        $campaign = ! empty($data['ref'])
            ? ContractorCampaign::where('code', $data['ref'])->where('is_active', true)->first()
            : null;

        $contractor = DB::transaction(function () use ($request, $data, $campaign) {
            $contractor = Contractor::create(
                collect($data)->except(['category_ids', 'areas', 'ref', 'agreed', 'documents', 'social_links', 'tax_ack', 'background_consent'])->all() + [
                    'status' => 'pending',
                    'source' => 'self',
                    'campaign_id' => $campaign?->id,
                    'social_links' => $this->cleanSocialLinks($data['social_links'] ?? null),
                ] + $this->consentAttributes($request, null, 'self')
            );
            $this->syncContractorLinks($contractor, $data);

            foreach ((array) $request->file('documents', []) as $i => $row) {
                $file = $row['file'] ?? null;
                if (! $file) {
                    continue;
                }
                $contractor->documents()->create([
                    'kind' => $request->input("documents.$i.kind"),
                    'path' => $file->store('contractors/' . $contractor->id, 'local'),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 190),
                    'mime' => (string) $file->getMimeType(),
                    'size' => (int) $file->getSize(),
                ]);
            }

            return $contractor;
        });

        // Emails go out after everything is saved.
        ContractorNotifier::send($contractor, 'applied');   // confirmation to the applicant
        ContractorNotifier::notifyTeam($contractor);        // alert to your team

        return response()->json(['message' => 'Thanks. Your application is in. We will contact you after we review it.', 'data' => []], 201);
    }
}
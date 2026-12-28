<?php
/**
 * Created by PhpStorm.
 * User: Fren
 * Date: 20-10-2017
 * Time: 9:35
 */

namespace App\Http\Controllers\Api\Campaign;

use App\Eco\Campaign\Campaign;
use App\Eco\Campaign\CampaignResponse;
use App\Eco\Contact\Contact;
use App\Eco\Opportunity\OpportunityStatus;
use App\Eco\Organisation\Organisation;
use App\Eco\QuotationRequest\QuotationRequestStatus;
use App\Eco\User\User;
use App\Helpers\Delete\Models\DeleteCampaign;
use App\Helpers\RequestInput\RequestInput;
use App\Http\Controllers\Api\ApiController;
use App\Http\RequestQueries\Campaign\Grid\RequestQuery;
use App\Http\Resources\Campaign\CampaignIntakesCollection;
use App\Http\Resources\Campaign\CampaignOpportunityCollection;
use App\Http\Resources\Campaign\CampaignPeek;
use App\Http\Resources\Campaign\CampaignWorkflowStatusPeek;
use App\Http\Resources\Campaign\FullCampaign;
use App\Http\Resources\Campaign\GridCampaign;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CampaignController extends ApiController
{

    private function authorizeCampaignAdministration(Campaign $campaign)
    {
        if ($campaign->administration_id && !in_array($campaign->administration_id, Auth::user()->administrations()->pluck('administrations.id')->toArray())) {
            abort(403);
        }
    }

    public function grid(RequestQuery $requestQuery)
    {
        $this->authorize('view', Campaign::class);

        $campaigns = $requestQuery->get();

        $campaigns->load(['type', 'status', 'responses', 'administration']);

        return GridCampaign::collection($campaigns)
            ->additional(['meta' => [
            'total' => $requestQuery->total(),
            ]
        ]);
    }

    public function show(Campaign $campaign)
    {
        $this->authorize('view', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->load([
            'administration',
            'measureCategories',
            'opportunityActions',
            'status',
            'type',
            'inspectionPlannedEmailTemplate',
            'inspectionRecordedEmailTemplate',
            'inspectionReleasedEmailTemplate',
            'inspectionPlannedMailbox',
            'defaultWorkflowMailbox',
            'campaignWorkflows',
            'campaignWorkflows.opportunityStatus',
            'campaignWorkflows.quotationRequestStatus',
            'responses.contact.primaryAddress',
            'organisations',
            'organisations.contact.contactPerson.contact',
            'coaches',
            'coaches.primaryAddress',
            'projectManagers',
            'projectManagers.primaryAddress',
            'externalParties',
            'externalParties.primaryAddress',
            'createdBy',
            'ownedBy',
            'tasks',
            'notes',
            'documents',
        ]);

        return FullCampaign::make($campaign);
    }

    public function intakes(Campaign $campaign)
    {
        $this->authorize('view', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $intakes = $campaign->intakes()->paginate(10);
        $intakes->load([
            'contact',
            'address',
        ]);

        return CampaignIntakesCollection::make($intakes);
    }

    public function opportunities(Campaign $campaign)
    {
        $this->authorize('view', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $opportunities = $campaign->opportunities()->paginate(10);
        $opportunities->load([
            'measureCategory',
            'intake.contact',
            'status',
            'quotationRequests',
        ]);

        return CampaignOpportunityCollection::make($opportunities);
    }

    public function store(Request $request, RequestInput $requestInput)
    {
        $this->authorize('manage', Campaign::class);

        $data = $requestInput
            ->string('name')->validate('required')->next()
            ->string('description')->onEmpty(null)->next()
            ->integer('administrationId')->validate('nullable|exists:administrations,id')->onEmpty(null)->alias('administration_id')->next()
            ->string('startDate')->validate('date')->onEmpty(null)->alias('start_date')->next()
            ->string('endDate')->validate('date')->onEmpty(null)->alias('end_date')->next()
            ->integer('statusId')->validate('exists:campaign_status,id')->onEmpty(null)->alias('status_id')->next()
            ->integer('typeId')->validate('required|exists:campaign_types,id')->alias('type_id')->next()
            ->boolean('subsidyPossible')->validate('required')->alias('subsidy_possible')->next()
            ->double('wozLimit')->whenMissing(null)->alias('woz_limit')->next()
            ->get();

        $campaign = new Campaign();
        $campaign->fill($data);

        if ($campaign->administration_id) {
            abort_unless(
                Auth::user()->administrations()
                    ->whereKey($campaign->administration_id)
                    ->exists(),
                403
            );
        }

        $campaign->save();

        $measureCategoryIds = explode(',', $request->measureCategoryIds);

        if ($measureCategoryIds[0] == '') {
            $measureCategoryIds = [];
        }

        $campaign->measureCategories()->sync($measureCategoryIds);

        $opportunityActionIds = explode(',', $request->opportunityActionIds);

        if ($opportunityActionIds[0] == '') {
            $opportunityActionIds = [];
        }

        $campaign->opportunityActions()->sync($opportunityActionIds);

        return FullCampaign::make($campaign->fresh());
    }

    public function update(Request $request, RequestInput $requestInput, Campaign $campaign)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $data = $requestInput
            ->string('name')->validate('required')->next()
            ->string('number')->validate('required')->next()
            ->string('description')->onEmpty(null)->next()
            ->integer('administrationId')->validate('nullable|exists:administrations,id')->onEmpty(null)->alias('administration_id')->next()
            ->string('startDate')->validate('nullable|date')->onEmpty(null)->alias('start_date')->next()
            ->string('endDate')->validate('nullable|date')->onEmpty(null)->alias('end_date')->next()
            ->integer('statusId')->validate('exists:campaign_status,id')->onEmpty(null)->alias('status_id')->next()
            ->integer('typeId')->validate('required|exists:campaign_types,id')->alias('type_id')->next()
            ->boolean('subsidyPossible')->alias('subsidy_possible')->next()
            ->double('wozLimit')->whenMissing(null)->alias('woz_limit')->next()
            ->get();

        $measureCategoryIds = explode(',', $request->measureCategoryIds);

        if ($measureCategoryIds[0] == '') {
            $measureCategoryIds = [];
        }

        $campaign->measureCategories()->sync($measureCategoryIds);

        $opportunityActionIds = explode(',', $request->opportunityActionIds);

        if ($opportunityActionIds[0] == '') {
            $opportunityActionIds = [];
        }

        $campaign->opportunityActions()->sync($opportunityActionIds);

        $campaign->fill($data);

        if ($campaign->isDirty('administration_id') && $campaign->administration_id) {
            abort_unless(
                Auth::user()->administrations()
                    ->whereKey($campaign->administration_id)
                    ->exists(),
                403
            );
        }

        $campaign->save();

        return FullCampaign::make($campaign->fresh());
    }
    public function updateInspection(Request $request, RequestInput $requestInput, Campaign $campaign)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $data = $requestInput
            ->integer('inspectionPlannedMailboxId')->validate('nullable|exists:mailboxes,id')->alias('inspection_planned_mailbox_id')->next()
            ->integer('inspectionPlannedEmailTemplateId')->validate('nullable|exists:email_templates,id')->alias('inspection_planned_email_template_id')->next()
            ->integer('inspectionRecordedEmailTemplateId')->validate('nullable|exists:email_templates,id')->alias('inspection_recorded_email_template_id')->next()
            ->integer('inspectionReleasedEmailTemplateId')->validate('nullable|exists:email_templates,id')->alias('inspection_released_email_template_id')->next()
            ->get();

        $data['inspection_planned_mailbox_id'] = $data['inspection_planned_mailbox_id'] != 0 ? $data['inspection_planned_mailbox_id'] : null;
        $data['inspection_planned_email_template_id'] = $data['inspection_planned_email_template_id'] != 0 ? $data['inspection_planned_email_template_id'] : null;
        $data['inspection_recorded_email_template_id'] = $data['inspection_recorded_email_template_id'] != 0 ? $data['inspection_recorded_email_template_id'] : null;
        $data['inspection_released_email_template_id'] = $data['inspection_released_email_template_id'] != 0 ? $data['inspection_released_email_template_id'] : null;

        $campaign->fill($data);
        $campaign->save();

        return FullCampaign::make($campaign->fresh());
    }

    public function updateWorkflowSetting(Request $request, RequestInput $requestInput, Campaign $campaign)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $data = $requestInput
            ->integer('defaultWorkflowMailboxId')->validate('nullable|exists:mailboxes,id')->alias('default_workflow_mailbox_id')->next()
            ->get();

        $data['default_workflow_mailbox_id'] = $data['default_workflow_mailbox_id'] != 0 ? $data['default_workflow_mailbox_id'] : null;

        $campaign->fill($data);
        $campaign->save();

        return FullCampaign::make($campaign->fresh());
    }

    public function destroy(Campaign $campaign)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        try {
            DB::beginTransaction();

            $deleteCampaign = new DeleteCampaign($campaign);
            $result = $deleteCampaign->delete();

            if(count($result) > 0){
                DB::rollBack();
                abort(412, implode(";", array_unique($result)));
            }

            DB::commit();
        } catch (\PDOException $e) {
            DB::rollBack();
            Log::error($e->getMessage());
            abort(501, 'Er is helaas een fout opgetreden.');
        }
    }

    public function attachResponse(Campaign $campaign, Contact $contact)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaignResponse = new CampaignResponse([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'date_responded' => new Carbon(),
        ]);
        $campaignResponse->save();
    }

    public function detachResponse(Campaign $campaign, Contact $contact)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->responses()->where('contact_id', $contact->id)->delete();
        $campaign->save();
    }

    public function attachOrganisation(Campaign $campaign, Organisation $organisation)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->organisations()->attach($organisation);
    }

    public function detachOrganisation(Campaign $campaign, Organisation $organisation)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->organisations()->detach($organisation);
    }

    public function attachCoach(Campaign $campaign, Contact $coach)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->coaches()->attach($coach);
    }

    public function detachCoach(Campaign $campaign, Contact $coach)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->coaches()->detach($coach);
    }

    public function attachProjectManager(Campaign $campaign, Contact $projectManager)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->projectManagers()->attach($projectManager);
    }

    public function detachProjectManager(Campaign $campaign, Contact $projectManager)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->projectManagers()->detach($projectManager);
    }

    public function attachExternalParty(Campaign $campaign, Contact $externalParty)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->externalParties()->attach($externalParty);
    }

    public function detachExternalParty(Campaign $campaign, Contact $externalParty)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->externalParties()->detach($externalParty);
    }

    public function peek()
    {
        $this->authorize('view', Campaign::class);

        $user = Auth::user();
        $campaignsQuery = Campaign::query()->whereAdministrationIds($user);

        $teamContactIds = $user->getTeamContactIds();
        if ($teamContactIds){
            $campaignsQuery->whereHas('intakes', function($query) use($teamContactIds){
                $query->whereIn('contact_id', $teamContactIds);
            });
        }

        $campaigns = $campaignsQuery->orderBy('id')->get();

        return CampaignPeek::collection($campaigns);
    }
    public function workflowStatuses(Campaign $campaign, $workflowForType = null)
    {
        $this->authorize('view', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        if($workflowForType === 'opportunity'){
            $existingOpportunityStatusIds = $campaign->campaignWorkflows()->get()->pluck('opportunity_status_id')->toArray();
            Log::info($existingOpportunityStatusIds);
            $workflowStatuses =  OpportunityStatus::orderBy('order')->get()->whereNotIn('id', $existingOpportunityStatusIds);
        } else if ($workflowForType === 'quotationrequest'){
            $existingQuotationRequestStatusIds = $campaign->campaignWorkflows()->get()->pluck('qotation_request_status_id')->toArray();
            $workflowStatuses =  QuotationRequestStatus::orderBy('opportunity_action_id')->orderBy('order')->get()->whereNotIn('id', $existingQuotationRequestStatusIds);
        } else {
            return null;
        }

        return CampaignWorkflowStatusPeek::collection($workflowStatuses);
    }

    public function peekNotFinished()
    {
        $this->authorize('view', Campaign::class);

        $campaigns = Campaign::query()
            ->whereAdministrationIds(Auth::user())
            ->where(function ($query) {
                $query->whereNull('status_id')
                    ->orWhere('status_id', '!=', Campaign::STATUS_CLOSED);
            })
            ->orderBy('id')
            ->get();

        return CampaignPeek::collection($campaigns);
    }

    public function associateOwner(Campaign $campaign, User $user)
    {
        $this->authorize('manage', Campaign::class);
        $this->authorizeCampaignAdministration($campaign);

        $campaign->ownedBy()->associate($user);
        $campaign->save();
    }
}
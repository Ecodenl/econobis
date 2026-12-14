<?php
/**
 * Created by PhpStorm.
 * User: Beheerder
 * Date: 12-09-2018
 * Time: 16:10
 */

namespace App\Http\Controllers\Api\Webform;


use App\Eco\Address\Address;
use App\Eco\Address\AddressEnergyConsumptionElectricity;
use App\Eco\Address\AddressEnergyConsumptionGas;
use App\Eco\Address\AddressType;
use App\Eco\AddressDongle\AddressDongle;
use App\Eco\AddressDongle\AddressDongleTypeDongle;
use App\Eco\AddressDongle\AddressDongleTypeReadOut;
use App\Eco\AddressEnergySupplier\AddressEnergySupplier;
use App\Eco\Campaign\Campaign;
use App\Eco\Contact\Contact;
use App\Eco\Contact\ContactType;
use App\Eco\ContactGroup\ContactGroup;
use App\Eco\ContactGroup\ContactGroupType;
use App\Eco\ContactNote\ContactNote;
use App\Eco\Cooperation\Cooperation;
use App\Eco\Country\Country;
use App\Eco\District\District;
use App\Eco\Document\Document;
use App\Eco\Document\DocumentCreatedFrom;
use App\Eco\EmailAddress\EmailAddress;
use App\Eco\EnergySupplier\EnergySupplier;
use App\Eco\EnergySupplier\EnergySupplierStatus;
use App\Eco\EnergySupplier\EnergySupplierType;
use App\Eco\FreeFields\FreeFieldsField;
use App\Eco\FreeFields\FreeFieldsFieldRecord;
use App\Eco\FreeFields\FreeFieldsTable;
use App\Eco\HousingFile\BuildingType;
use App\Eco\HousingFile\EnergyLabel;
use App\Eco\HousingFile\EnergyLabelStatus;
use App\Eco\HousingFile\HousingFile;
use App\Eco\HousingFile\HousingFileApplication;
use App\Eco\HousingFile\HousingFileHoomHousingStatus;
use App\Eco\HousingFile\HousingFileSpecification;
use App\Eco\HousingFile\RoofType;
use App\Eco\Intake\Intake;
use App\Eco\Intake\IntakeReason;
use App\Eco\Intake\IntakeStatus;
use App\Eco\IntakeSource\IntakeSource;
use App\Eco\Measure\Measure;
use App\Eco\Measure\MeasureCategory;
use App\Eco\Occupation\Occupation;
use App\Eco\Occupation\OccupationContact;
use App\Eco\Opportunity\Opportunity;
use App\Eco\Opportunity\OpportunityAction;
use App\Eco\Opportunity\OpportunityStatus;
use App\Eco\Order\Order;
use App\Eco\Order\OrderCollectionFrequency;
use App\Eco\Order\OrderPaymentType;
use App\Eco\Order\OrderProduct;
use App\Eco\Order\OrderStatus;
use App\Eco\Organisation\Organisation;
use App\Eco\ParticipantMutation\ParticipantMutation;
use App\Eco\ParticipantMutation\ParticipantMutationStatus;
use App\Eco\ParticipantMutation\ParticipantMutationType;
use App\Eco\ParticipantProject\ParticipantProject;
use App\Eco\ParticipantProject\ParticipantProjectPayoutType;
use App\Eco\Person\Person;
use App\Eco\PhoneNumber\PhoneNumber;
use App\Eco\Product\Product;
use App\Eco\Project\Project;
use App\Eco\QuotationRequest\QuotationRequest;
use App\Eco\QuotationRequest\QuotationRequestStatus;
use App\Eco\Task\Task;
use App\Eco\Task\TaskProperty;
use App\Eco\Task\TaskPropertyValue;
use App\Eco\Task\TaskType;
use App\Eco\Team\Team;
use App\Eco\Title\Title;
use App\Eco\User\User;
use App\Eco\Webform\Webform;
use App\Eco\Webform\WebformActionCode;
use App\Eco\Webform\WebformActionGuard;
use App\Eco\Webform\WebformApiType;
use App\Helpers\Address\AddressHelper;
use App\Helpers\ContactGroup\ContactGroupHelper;
use App\Helpers\Laposta\LapostaMemberHelper;
use App\Helpers\Project\RevenuesKwhHelper;
use App\Helpers\Workflow\IntakeWorkflowHelper;
use App\Helpers\Workflow\TaskWorkflowHelper;
use App\Http\Controllers\Api\Address\AddressController;
use App\Http\Controllers\Api\AddressEnergySupplier\AddressEnergySupplierController;
use App\Http\Controllers\Api\Contact\ContactController;
use App\Http\Controllers\Api\ParticipantMutation\ParticipantMutationController;
use App\Http\Controllers\Controller;
use App\Notifications\WebformRequestProcessed;
use Carbon\Carbon;
use CMPayments\IBAN;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ExternalWebformController extends Controller
{

    protected $logs = [];

    /**
     * Het contact record aangemaakt of gevonden.
     * Bij dit contact wordt eventueel nog hoomdossier aanmaken.
     * Voor taskToContact hebben we dan ook intake en housingFile nodig (indien aangemaakt).
     * @var Contact|null
     */
    protected $contact = null;
    private bool $isVve = false;
    private bool $isPerson = false;
    private bool $isOrganisation = false;
    protected $responsibleIds = [];
    protected $intake = null;
    protected $housingFile = null;

    /**
     * Het address record aangemaakt of gevonden obv postcode en huisnummer.
     * Aan dit address worden eventuele andere gegevens gekoppeld die op adres niveau gekoppeld moeten worden.
     * @var null
     */
    protected $address = null;

    /**
     * Array om meldingen in op te slaan die uiteindelijk in de taak omschrijving moeten worden toegevoegd.
     * @var array
     */
    protected $taskErrors = [];

    /**
     * Als er een group is gevonden en de contact aan een group gekoppeld kon worden moet deze groep ook aan de taak worden gekoppeld.
     * Om heen en weer sturen van deze Group tussen functies te voorkomen deze maar in de class opgeslagen.
     *
     * @var ContactGroup|null
     */
    protected $contactGroup = null;
    protected $contactGroups = null;

    /**
     * Als er een kans is gemaakt bij een intake, dan moet deze kans ook aan de taak worden gekoppeld.
     * Om heen en weer sturen van deze Opportunity tussen functies te voorkomen deze maar in de class opgeslagen.
     *
     * @var Opportunity|null
     */
    protected $opportunityForTask = null;

    /**
     * Het gevonden webform hebben we op nog een aantal plekken nodig, daarom in class opslaan
     * @var Webform|null
     */
    protected $webform = null;

    private $contactActie = null;
    private $newContactCreated = false;
    private $contactIdToEmailNewContactToGroup = null;
    private $contactIdToEmailNewContactPersonToGroup = null;
    private $contactGroupIdsToEmailNewContactPersonToGroup = [];
    private $processEmailNewContactToGroup = false;
    private $processEmailNewContactPersonToGroup = false;
    private $newTaskToEmail = [];
    private $processWorkflowEmailNewTask = false;
    private $createHoomDossier = false;
    private $createOpportunityToEmail = [];
    private $processWorkflowCreateOpportunity = false;
    private $onlyCheckLastName = false;
    private $decimalSeparator = ',';

    public function post(string $apiKey, Request $request)
    {
        $data = $this->getDataFromRequest($request);
        $this->createHoomDossier = (bool)$data['contact']['create_hoom_dossier'];
        $this->responsibleIds = $data['responsible_ids'];
        $this->newTaskToEmail = [];
        $this->processWorkflowEmailNewTask = false;
        $this->createOpportunityToEmail = [];
        $this->processWorkflowCreateOpportunity = false;

        try {
            \DB::transaction(function () use ($request, $apiKey, $data ) {
                $this->doPost($apiKey, $request, $data);
            });
        } catch (WebformException $e) {
            // Er is een bewuste fout vanuit het verwerken van de aanroep onstaan
            // Deze kan worden weergegeven in het log.
            // Doordat er een fout is ontstaan tijdens de transaction, worden alle DB wijzigingen teruggedraaid.
            $this->log('Fout opgetreden: ' . $e->getMessage());
            $this->log('Gehele API aanroep is ongedaan gemaakt!');

            // Log wegschrijven naar laravel logbestand
            $this->logInfo();

            // Log emailen naar verantwoordelijke(n)
            $this->mailLog($request->all(), false, $this->webform);

            // Logregels weegeven ter info voor degene die de functie aanroept
            return Response::json($this->logs, $e->getStatusCode());
        } catch (\Exception $e) {
            // Er is een onbekende fout opgetreden, dit is een systeemfout en willen we dus niet weergeven.
            // Log dus aanvullen met 'Onbekende fout'
            // Doordat er een fout is ontstaan tijdens de transaction, worden alle DB wijzigingen teruggedraaid.
            $this->log('Onbekende fout opgetreden.');
            $this->log('Gehele API aanroep is ongedaan gemaakt!');

            // Log wegschrijven naar laravel logbestand
            $this->logInfo();

            // Exception onderwater raporteren zonder 'er uit te klappen'
            // Zo is de error terug te vinden in de logs en evt Slack
            report($e);
            $this->log('Error is gerapporteerd.');

            // Log emailen naar verantwoordelijke(n)
            $this->mailLog($request->all(), false, $this->webform);

            // Logregels weegeven ter info voor degene die de functie aanroept
            return Response::json($this->logs, 500);
        }

        $this->log('Aanroep succesvol afgerond tot nu toe. Eventueel verwerken van deelname, order, taak en aanmaak Hoomdossier volgen nog.');
        try {
            \DB::transaction(function () use ( $data ) {
                $this->doPostMore($data);
            });
        } catch (WebformException $e) {
            // Er is een bewuste fout vanuit het verwerken van de aanroep onstaan
            // Deze kan worden weergegeven in het log.
            // Doordat er een fout is ontstaan tijdens deze vervolg-transaction,
            // worden alleen de wijzigingen uit deze vervolgverwerking teruggedraaid.
            $this->log('Fout opgetreden verwerking in vervolg verwerking: ' . $e->getMessage());
            $this->log('API aanroep vervolg is ongedaan gemaakt!');

            // Log wegschrijven naar laravel logbestand
            $this->logInfo();

            // Log emailen naar verantwoordelijke(n)
            $this->mailLog($request->all(), false, $this->webform);

            // Logregels weegeven ter info voor degene die de functie aanroept
            return Response::json($this->logs, $e->getStatusCode());
        } catch (\Exception $e) {
            // Er is een onbekende fout opgetreden, dit is een systeemfout en willen we dus niet weergeven.
            // Log dus aanvullen met 'Onbekende fout'
            // Doordat er een fout is ontstaan tijdens deze vervolg-transaction,
            // worden alleen de wijzigingen uit deze vervolgverwerking teruggedraaid.
            $this->log('Onbekende fout opgetreden in vervolg verwerking.');
            $this->log('API aanroep vervolg is ongedaan gemaakt!');

            // Log wegschrijven naar laravel logbestand
            $this->logInfo();

            // Exception onderwater raporteren zonder 'er uit te klappen'
            // Zo is de error terug te vinden in de logs en evt Slack
            report($e);
            $this->log('Error is gerapporteerd.');

            // Log emailen naar verantwoordelijke(n)
            $this->mailLog($request->all(), false, $this->webform);

            // Logregels weegeven ter info voor degene die de functie aanroept
            return Response::json($this->logs, 500);
        }

        $this->logInfo();
        return Response::json($this->logs);
    }

    protected function doPost(string $apiKey, Request $request, $data)
    {
        // Geëncrypte strings kunnen variëren, daarom alle models ophalen en op gedecrypte key filteren
        $webform = Webform::all()->first(function ($webform) use ($apiKey) {
            if ($webform->api_key != $apiKey) return false;
            if ($webform->date_start && $webform->date_start->gt((new Carbon())->startOfDay())) return false;
            if ($webform->date_end && $webform->date_end->lt((new Carbon())->startOfDay())) return false;
            return true;
        });
        if (!$webform) {
            $this->log('Webform met code ' . $apiKey . ' is niet gevonden.');
            $this->error('Webform not found', 404);
        } else {
            $this->webform = $webform;
            $this->log('Webform met id ' . $webform->id . ' gevonden bij code ' . $apiKey . '.');
        }

        if ($this->isVve && $data['contact']['organisation_name'] === '') {
            $this->error('Organisatienaam is verplicht bij een VvE-aanmelding.', 422);
        }


        // Bij een VvE-aanmelding is een geldig verbindingstype verplicht.
        if ($this->isVve) {
            $this->validateOccupationForVve($data);
        }

        $this->validateApiTypeForExternalWebform($webform);

        $this->checkMaxRequests($webform);

        // Add opportunity to existing intake
        if ($data['intake']['intake_id']) {
            $this->addOpportunityToExistingIntake($data['intake'], $data['opportunity'], $data['quotation_request'], $webform);
        }
        // Add quotationrequest to existing opportunity
        if ($data['opportunity']['opportunity_id']) {
            $this->addQuotationRequestToExistingOpportunity($data['opportunity'], $data['quotation_request'], $webform);
        }

        // Update quotationrequest
        if ($data['quotation_request']['quotation_request_id']) {
            $this->updateQuotationRequest($data['quotation_request'], $data['opportunity'], $webform);
        }

        // after adding to existing intake and/or opportuntiy we are done
        if ($data['intake']['intake_id'] || $data['opportunity']['opportunity_id'] || $data['quotation_request']['quotation_request_id']) {
            return;
        }

        $contact = $this->updateOrCreateContact($data['responsible_ids'], $data['contact'], (isset($data['free_field_contact']) ? $data['free_field_contact'] : null), $webform);

        // Indien contact gevonden en niet new aangemaakt.
        if($contact && !$this->newContactCreated){
            // IBAN nummer meegegeven, dan deze wijzigen.
            // En hoeft dus niet als IBAN niet is meegegeven (leeg maken / verwijderen van IBAN via mutatie kan dus niet).
            // Voor IBAN tnv idem
            if($data['contact']['iban'] != ''
                && $data['contact']['iban'] != $contact->iban){
                $iban = $this->checkIban($data['contact']['iban'], 'contact.');
                $contact->iban = $iban;
                $contact->save();
                $this->log("IBAN gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");
            }
            // IBAN tnv meegegeven, dan deze wijzigen.
            if($data['contact']['iban_attn'] != ''
                && $data['contact']['iban_attn'] != $contact->iban_attn){
                $contact->iban_attn = $data['contact']['iban_attn'];
                $contact->save();
                $this->log("IBAN tnv gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");
            }

            // Incasso machting gewijzigd.
            if($data['contact']['is_collect_mandate'] != ''){
                $isCollectMandate = (bool)$data['contact']['is_collect_mandate'];
                $contact->is_collect_mandate = $isCollectMandate;
                $this->log("Incasso machtiging Ja/Nee gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");

                if(!$isCollectMandate){
                    $contact->collect_mandate_code = '';
                    $contact->collect_mandate_signature_date = null;
                    $contact->collect_mandate_first_run_date = null;
                    $contact->collect_mandate_collection_schema = '';
                }else{
                    if($data['contact']['collect_mandate_code'] == '' && $contact->collect_mandate_code == '') {
                        $data['contact']['collect_mandate_code'] = $contact->number;
                    }
                    if($data['contact']['collect_mandate_signature_date'] == '' && $contact->collect_mandate_signature_date == null) {
                        $data['contact']['collect_mandate_signature_date'] = Carbon::now();
                    }
                    if($data['contact']['collect_mandate_first_run_date'] == '' && $contact->collect_mandate_first_run_date == null) {
                        $data['contact']['collect_mandate_first_run_date'] = Carbon::now()->addMonth()->startOfMonth();
                    }
                    if($data['contact']['collect_mandate_collection_schema'] == '' && $contact->collect_mandate_collection_schema == '') {
                        $data['contact']['collect_mandate_collection_schema'] = 'core';
                    }
                    // Incasso machtigingskenmerk gewijzigd.
                    if($data['contact']['collect_mandate_code'] != '' && $data['contact']['collect_mandate_code'] != $contact->collect_mandate_code){
                        $contact->collect_mandate_code = $data['contact']['collect_mandate_code'];
                        $this->log("Incasso machtigingskenmerk gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");
                    }
                    // Incasso ondertekening datum gewijzigd.
                    if($data['contact']['collect_mandate_signature_date'] != '' && $data['contact']['collect_mandate_signature_date'] != $contact->collect_mandate_signature_date){
                        $contact->collect_mandate_signature_date = Carbon::make($data['contact']['collect_mandate_signature_date']);
                        $this->log("Incasso ondertekening datum gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");
                    }
                    // Incasso eerste datum gewijzigd.
                    if($data['contact']['collect_mandate_first_run_date'] != '' && $data['contact']['collect_mandate_first_run_date'] != $contact->collect_mandate_first_run_date){
                        $contact->collect_mandate_first_run_date = Carbon::make($data['contact']['collect_mandate_first_run_date']);
                        $this->log("Incasso eerste datum gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");
                    }
                    // Incasso schema gewijzigd.
                    if($data['contact']['collect_mandate_collection_schema'] != '' && $data['contact']['collect_mandate_collection_schema'] != $contact->collect_mandate_collection_schema){
                        $contact->collect_mandate_collection_schema = $data['contact']['collect_mandate_collection_schema'];
                        $this->log("Incasso schema gewijzigd bij contact " . $contact->full_name . " (".$contact->number.").");
                    }
                }
                $contact->save();
            }
        }

        if ($this->address) {
            $this->addEnergySupplierToAddress($this->address, $data['energy_supplier']);
            $this->addEnergyConsumptionGasToAddress($this->address, $data['address_energy_consumption_gas']);
            $this->addEnergyConsumptionElectricityToAddress($this->address, $data['address_energy_consumption_electricity']);

            $this->addDongleToAddress($this->address, $data['dongle'], $webform);

            $intake = $this->addIntakeToAddress($this->address, $data['intake'], $data['opportunity'], $data['quotation_request'], $webform);
            $housingFile = $this->addHousingFileToAddress($this->address, $data['housing_file'], $webform);

            //freeFieldsFieldRecords address updaten
            $tableId = FreeFieldsTable::where('table', 'addresses')->first()->id;
            $this->setFreeFieldsFieldRecords($this->address, (isset($data['free_field_address']) ? $data['free_field_address'] : null), $tableId);
        } else {
            $intake = null;
            $housingFile = null;


            if($data['contact']['address_postal_code'] && $data['contact']['address_number'] && $data['contact']['address_addition']){
                $address = $contact->addresses()
                    ->where('postal_code', $data['contact']['address_postal_code'])
                    ->where('number', $data['contact']['address_number'])
                    ->where('addition', $data['contact']['address_addition'])
                    ->first();
                if($address){
                    //freeFieldsFieldRecords updaten
                    $tableId = FreeFieldsTable::where('table', 'addresses')->first()->id;
                    $this->setFreeFieldsFieldRecords($address, (isset($data['free_field_address']) ? $data['free_field_address'] : null), $tableId);
                } else {
                    $this->log("Er is geen adres gevonden en kon ook niet aangemaakt worden met huidige gegevens, evt. intake en/of woondossier en/of vrij velden konden niet worden aangemaakt/bijgewerkt.");
                }
            } else {
                $this->log("Er is geen adres meegegeven, evt. intake en/of woondossier en/of vrij velden konden niet worden aangemaakt/bijgewerkt.");
            }
        }

        // Bewaar intake en housingfile voor verdere acties later hiermee
        $this->contact = $contact;
        $this->intake = $intake;
        $this->housingFile = $housingFile;
    }

    /**
     * @param array $data
     * @return void
     */
    private function doPostMore(array $data): void
    {
        if ($this->contact) {
            $participation = $this->addParticipationToContact($this->contact, $data['participation'], $this->webform);
            $order = $this->addOrderToContact($this->contact, $data['order']);
            $this->addTaskToContact($this->contact, $data['responsible_ids'], $data['task'], $this->webform, $this->intake, $this->housingFile, $participation, $order);
        }

        // evt nog Hoomdossier aanmaken indien van toepassing
        if ($this->createHoomDossier) {
            $this->doCreateHoomDossier();
        }

        // evt nog ProcessEmailNewContactToGroup uitvoeren
        if ($this->processEmailNewContactToGroup) {
            $this->doProcessEmailNewContactToGroup($data['contact']);
        }

        // evt nog ProcessEmailNewContactPersonToGroup uitvoeren
        if ($this->processEmailNewContactPersonToGroup) {
            $this->doProcessEmailNewContactPersonToGroup();
        }

        // evt nog processWorkflowEmailNewTask uitvoeren
        if ($this->processWorkflowEmailNewTask) {
            foreach ($this->newTaskToEmail as $newTaskId) {
                $newTask = Task::find($newTaskId);
                if ($newTask && $newTask->type && $newTask->type->uses_wf_new_task) {
                    $taskWorkflowHelper = new TaskWorkflowHelper($newTask);
                    $processed = $taskWorkflowHelper->processWorkflowEmailNewTask();
                    if ($processed) {
                        $this->log('Nieuwe taak (id: ' . $newTask->id . ') gemaild aan verantwoordelijke.');
                        $newTask->date_sent_wf_new_task = Carbon::now();
                        $newTask->save();
                    } else {
                        $this->log('Nieuwe taak (id: ' . $newTask->id . ') NIET gemaild aan verantwoordelijke.');
                    }
                }

            }
        }

        if ($data['quotation_request_visit']['status_id']) {
            $this->updateLatestQuotationRequestVisitStatus($data['quotation_request_visit']);
        }

        // evt nog processWorkflowCreateOpportunity uitvoeren
        if ($this->processWorkflowCreateOpportunity) {
            foreach ($this->createOpportunityToEmail as $measureCategoryId) {
                $measureCategory = MeasureCategory::find($measureCategoryId);
                if ($this->intake && $measureCategory && $measureCategory->uses_wf_create_opportunity) {
                    $this->log("Intake interesse (maatregel categorie) '" . $measureCategory->name . "' heeft workflow kans maken. Deze uitvoeren");
                    $intakeWorkflowHelper = new IntakeWorkflowHelper($this->intake, $measureCategory);
                    $processed = $intakeWorkflowHelper->processWorkflowCreateOpportunity();

                    if ($processed) {
                        $this->log('Workflow kans maken uitgevoerd.');
                    } else {
                        $this->log('Workflow kans maken NIET uitgevoerd.');
                    }
                }
            }
        }
    }

    protected function getDataFromRequest(Request $request)
    {
        $mapping = [
            'general' => [
                'decimaal_scheidingsteken' => 'decimal_separator'
            ],
            'responsible_ids' => [
                'verantwoordelijke_gebruiker_id' => 'responsible_user_id',
                'verantwoordelijke_team_id' => 'responsible_team_id',
            ],
            'contact' => [
                // Contact
                'contact_nummer' => 'number',
                'titel_id' => 'title_id',
                'voorletters' => 'initials',
                'voornaam' => 'first_name',
                'tussenvoegsel' => 'last_name_prefix',
                'achternaam' => 'last_name',
                'geboortedatum' => 'date_of_birth',
                // Organisation
                'organisatienaam' => 'organisation_name',
                'is_vve' => 'is_vve',
                'kvk' => 'chamber_of_commerce_number',
                'btw_nr' => 'vat_number',
                'website' => 'website',
                // Address
                'adres_type_id' => 'address_type_id',
                'adres_straat' => 'address_street',
                'adres_huisnummer' => 'address_number',
                'adres_toevoeging' => 'address_addition',
                'adres_postcode' => 'address_postal_code',
                'adres_plaats' => 'address_city',
                'adres_land_id' => 'address_country_id',
                // Ean elektra
                'energieleverancier_ean_code_elektra' => 'ean_electricity',
                // PhoneNumber
                'telefoonnummer' => 'phone_number',
                // ContactNotes
                'contact_opmerkingen' => 'contact_notes',
                // ContactEmail
                'emailadres' => 'email_address',
                // Iban en Iban tnv
                'iban' => 'iban',
                'iban_tnv' => 'iban_attn',
                'akkoord_privacybeleid' => 'did_agree_avg',
                'datum_akkoord_privacybeleid' => 'date_did_agree_avg',
                'incasso_machtiging' => 'is_collect_mandate',
                'incasso_machtigingskenmerk' => 'collect_mandate_code',
                'incasso_ondertekening_datum' => 'collect_mandate_signature_date',
                'incasso_eerste_datum' => 'collect_mandate_first_run_date',
                'incasso_schema' => 'collect_mandate_collection_schema',
                // Groep
                'contact_groep' => 'group_name',
                'contact_groep_ids' => 'contact_group_ids',
                'contact_groep_contactpersoon' => 'group_name_contactperson',
                'contact_groep_ids_contactpersoon' => 'contact_group_ids_contactperson',
                // Hoomdossier aanmaken
                'hoomdossier_aanmaken' => 'create_hoom_dossier',
                'forceer_nieuw_contact' => 'force_new_contact',
                // Documenten
                'bijlage' => 'contact_attachment',
                'bijlage2' => 'contact_attachment_2',
                'bijlage3' => 'contact_attachment_3',
                // Verbinding
                'verbinding_met_contact_id' => 'occupation_contact_id',
                'verbinding_type_id' => 'occupation_id',
            ],
            'address_energy_consumption_gas' => [
                // Address energy consumption gas
                'verbruik_gas_begindatum' => 'date_begin',
                'verbruik_gas_einddatum' => 'date_end',
                'verbruik_gas_verbruik_m3' => 'consumption',
                'verbruik_gas_voorgesteld_tarief_variabel' => 'proposed_variable_rate',
                'verbruik_gas_voorgesteld_tarief_vast' => 'proposed_fixed_rate',
                'verbruik_gas_variabele_kosten' => 'total_variable_costs',
                'verbruik_gas_vaste_kosten' => 'total_fixed_costs',
            ],
            'address_energy_consumption_electricity' => [
                // Address energy consumption gas
                'verbruik_electriciteit_begindatum' => 'date_begin',
                'verbruik_electriciteit_einddatum' => 'date_end',
                'verbruik_electriciteit_verbruik_hoog' => 'consumption_high',
                'verbruik_electriciteit_verbruik_laag' => 'consumption_low',
                'verbruik_electriciteit_terug_hoog' => 'return_high',
                'verbruik_electriciteit_terug_laag' => 'return_low',
                'verbruik_electriciteit_voorgesteld_tarief_variabel_hoog' => 'proposed_variable_rate_high',
                'verbruik_electriciteit_voorgesteld_tarief_vast_hoog' => 'proposed_variable_rate_low',
                'verbruik_electriciteit_voorgesteld_tarief_variabel_laag' => 'proposed_fixed_rate_high',
                'verbruik_electriciteit_voorgesteld_tarief_vast_laag' => 'proposed_fixed_rate_low',
                'verbruik_electriciteit_variabele_kosten_hoog' => 'total_variable_costs_high',
                'verbruik_electriciteit_vaste_kosten_hoog' => 'total_variable_costs_low',
                'verbruik_electriciteit_variabele_kosten_laag' => 'total_fixed_costs_high',
                'verbruik_electriciteit_vaste_kosten_laag' => 'total_fixed_costs_low',
            ],
            'energy_supplier' => [
                // AddressEnergySupplier
                'energieleverancier_id' => 'energy_supplier_id',
                'energieleverancier_klantnummer' => 'es_number',
                'energieleverancier_type_id' => 'energy_supply_type_id',
                'energieleverancier_klant_sinds' => 'member_since',
//                'energieleverancier_ean_code_elektra' => 'ean_electricity',
                'energieleverancier_status' => 'energy_supply_status_id',
//                'energieleverancier_huidig' => 'is_current_supplier',
            ],
            'dongle' => [
                'dongel_type_uitlezing_id' => 'dongle_type_read_out_id',
                'dongel_mac_nummer' => 'dongle_mac_number',
                'dongel_type_dongel_id' => 'dongle_type_dongle_id',
                'dongel_koppeling_energie_id' => 'dongle_energy_id',
                'dongel_datum_ondertekening' => 'dongle_date_signed',
                'dongel_start_datum' => 'dongle_date_start',
                'dongel_eind_datum' => 'dongle_date_end',
            ],
            'participation' => [
                // ParticipantProject
                'deelname_project_id' => 'project_id',
                'deelname_iban_uitkering' => 'iban_payout',
                'deelname_iban_uitkering_tnv' => 'iban_payout_attn',
                'deelname_jaarlijks_verbruik' => 'power_kwh_consumption',
                'deelname_uitkeren_op_id' => 'payout_type_id',
                'deelname_akkoord_regelement' => 'did_accept_agreement',
                'deelname_datum_akkoord_regelement' => 'date_did_accept_agreement',
                'deelname_projectinformatie_begrepen' => 'did_understand_info',
                'deelname_datum_projectinformatie_begrepen' => 'date_did_understand_info',
                // ParticipantMutation
                'deelname_mutatie_status_id' => 'participation_mutation_status_id',
                'deelname_mutatie_aantal' => 'participation_mutation_quantity',
                'deelname_mutatie_bedrag' => 'participation_mutation_amount',
                'deelname_mutatie_ingangs_datum' => 'participation_mutation_date',
                'deelname_mutatie_betaal_datum' => 'participation_mutation_date_payment',
                'deelname_mutatie_betalingskenmerk' => 'participation_mutation_payment_reference',
                'deelname_mutatie_contract_retour' => 'participation_mutation_date_contract_retour',
            ],
            'order' => [
                // Order / OrderProduct
                'order_product_id' => 'product_id',
                'order_variabele_prijs' => 'variable_price',
                'order_aantal' => 'amount',
//                'order_iban' => 'iban',
//                'order_iban_tnv' => 'iban_attn',
                'order_betaalwijze_id' => 'payment_type_id',
                'order_status_id' => 'status_id',
                'order_nota_frequentie_id' => 'collection_frequency_id',
                'order_volgende_nota_datum' => 'date_next_invoice',
                'order_begindatum' => 'date_start',
                'order_eerste_notadatum_start_op' => 'date_period_start_first_invoice',
                'order_aanvraagdatum' => 'date_requested',
                'order_betreft' => 'subject',
                'order_opmerking' => 'invoice_text',
            ],
            'intake' => [
                // Intake
                'intake_id' => 'intake_id',
                'intake_id_extern' => 'external_code',
                'intake_campagne_id' => 'campaign_id',
                'intake_motivatie_ids' => 'reason_ids',
                'intake_maatregel_id' => 'measure_id',
                'intake_maatregel_ids' => 'measure_ids',
                'intake_interesse_ids' => 'measure_categorie_ids',
                'intake_aanmeldingsbron_ids' => 'source_ids',
                'intake_status_id' => 'status_id',
                'intake_opmerkingen_bewoner' => 'note',
                'intake_kans_bijlage' => 'intake_opportunity_attachment',
                'intake_kans_bijlage2' => 'intake_opportunity_attachment_2',
                'intake_kans_bijlage3' => 'intake_opportunity_attachment_3',
            ],
            'opportunity' => [
                'kans_id' => 'opportunity_id',
                'kans_code' => 'opportunity_code',
            ],
            'quotation_request' => [
                'kansactie_id' => 'quotation_request_id',
                'kansactie_aanmaken' => 'opportunity_action_type_code_ref',
//                'kansactie_type' => 'opportunity_action_type',
                'kansactie_org_of_coach' => 'coach_or_organisation_id',
                'kansactie_omschrijving' => 'quotation_text',
                'kansactie_status' => 'status_code_ref',
                'kansactie_datum_afspraak' => 'date_planned',
                'kansactie_datum_afgehandeld' => 'date_recorded',
                'kansactie_opmerking_coach' => 'coach_or_organisation_note',
                'kansactie_opmerking_projectleider' => 'projectmanager_note',
                'kansactie_opmerking_externe_partij' => 'externalparty_note',
                'kansactie_opmerking_bewoner' => 'client_note',
                'kansactie_budgetaanvraag_bedrag' => 'quotation_amount',
                'kansactie_budgetaanvraag_kosten_aanpassing' => 'cost_adjustment',
                'kansactie_bijlage' => 'quotation_request_attachment',
                'kansactie_bijlage2' => 'quotation_request_attachment_2',
                'kansactie_bijlage3' => 'quotation_request_attachment_3',

                'kansactie_datum_afspraakpoging_1' => 'date_planned_attempt1',
                'kansactie_datum_afspraakpoging_2' => 'date_planned_attempt2',
                'kansactie_datum_afspraakpoging_3' => 'date_planned_attempt3',
                'kansactie_datum_uitgebracht' => 'date_released',
                'kansactie_datum_akkoord_bewoner' => 'date_approved_client',
                'kansactie_datum_akkoord_projectleider' => 'date_approved_project_manager',
                'kansactie_datum_akkoord_toekenning' => 'date_approved_external',
                'kansactie_datum_toekenning_in_behandeling' => 'date_under_review',
                'kansactie_datum_uitgevoerd' => 'date_executed',
                'kansactie_bedrag_toekenning' => 'award_amount',
                'kansactie_datum_vaststelling_in_behandeling' => 'date_under_review_determination',
                'kansactie_datum_akkoord_vaststelling' => 'date_approved_determination',
                'kansactie_bedrag_vaststelling' => 'amount_determination',
                'kansactie_afspraak_kalender_id' => 'opportunity_action_district_id',
                'kansactie_kalender_duratie' => 'duration_minutes',
            ],
            'housing_file' => [
                // HousingFile
                'woondossier_woningtype_id' => 'building_type_id',
                'woondossier_bouwjaar' => 'build_year',
                'woondossier_koophuis' => 'is_house_for_sale',
                'woondossier_monument' => 'is_monument',
                'woondossier_gebruiksoppervlakte' => 'surface',
                'woondossier_daktype_id' => 'roof_type_id',
                'woondossier_energielabel_id' => 'energy_label_id',
                'woondossier_aantal_bouwlagen' => 'floors',
                'woondossier_status_energielabel_id' => 'energy_label_status_id',
                'woondossier_aantal_bewoners' => 'number_of_residents',
                'woondossier_opbrengst_zonnepanelen' => 'revenue_solar_panels',
                'woondossier_opmerking' => 'remark',
                'woondossier_opmerking_coach' => 'remark_coach',
                'woondossier_verbruik_elektriciteit' => 'amount_electricity',
                'woondossier_verbruik_gas' => 'amount_gas',
                'woondossier_stooktemperatuur' => 'boiler_setting_comfort_heat',
                'woondossier_maatregelen_ids' => 'measure_ids',
                'woondossier_maatregelen_campagne_id' => 'measure_campaign_id',
                'woondossier_maatregelen_datums_realisatie' => 'measure_dates',
                'woondossier_maatregelen_antwoorden' => 'measure_answers',
                'woondossier_maatregelen_status_ids' => 'measure_status_ids',
                'woondossier_maatregelen_verdieping_ids' => 'measure_floors_ids',
                'woondossier_maatregelen_zijde_ids' => 'measure_sides_ids',
                'woondossier_maatregelen_type_merken' => 'measure_type_brands',
            ],
            'quotation_request_visit' => [
                'kansactie_update_afspraak_status' => 'status_id',
                'kansactie_update_afspraak_campagne' => 'campaign_id',
                'kansactie_update_afspraak_coach' => 'coach_id',
            ]
        ];

        // Vrije velden contacten
        $freeFieldsTable = FreeFieldsTable::where('table', 'contacts')->first();
        if($freeFieldsTable && $freeFieldsTable->prefix_field_name_webform != null) {
            foreach (FreeFieldsField::whereNotNull('field_name_webform')->where('table_id', $freeFieldsTable->id)->get() as $freeFieldsField) {
                $mapping['free_field_contact'][$freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform] = $freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform;
            }
        }
        // Vrije velden adressen
        $freeFieldsTable = FreeFieldsTable::where('table', 'addresses')->first();
        if($freeFieldsTable && $freeFieldsTable->prefix_field_name_webform != null) {
            foreach (FreeFieldsField::whereNotNull('field_name_webform')->where('table_id', $freeFieldsTable->id)->get() as $freeFieldsField) {
                $mapping['free_field_address'][$freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform] = $freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform;
            }
        }

        // Task properties toevoegen met prefix 'taak_'
        foreach (TaskProperty::all() as $taskProperty) {
            $mapping['task']['taak_' . $taskProperty->code] = $taskProperty->code;
        }
        $mapping['task']['taak_type_id'] = 'type_id';
        $mapping['task']['taak_einddatum'] = 'date_planned_finish';
        $mapping['task']['taak_dagen_einddatum'] = 'days_planned_finish';
        $mapping['task']['taak_afgehandeld'] = 'finished';
        $mapping['task']['taak_campagne_id'] = 'campaign_id';

        $mapping['task']['taak_opmerkingen'] = 'note';

        // geen organisatie, geen voorletters, voornaam en tussenvoegsel maar wel achternaam, dan alleen checks op achternaam.
        if (($this->isVve || empty(trim($request->input('organisatienaam', ''))))
            && !$request->input('voorletters')
            && !$request->input('voornaam')
            && !$request->input('tussenvoegsel')
            && !empty(trim($request->input('achternaam', '')))
        ) {
            $this->onlyCheckLastName = true;
        }

        $data = [];
        foreach ($mapping as $groupname => $fields) {

            foreach ($fields as $inputName => $outputName) {
                // Alle input standaard waarde '' meegeven.
                // Op deze manier hoeven we later alleen op lege string te checken...
                // ... ipv bijv. if(!isset() || is_null($var) || $var = '')
                // Niet voor vrije velden, daar willen we wel op niet gezet kunnen checken.
                // en ook voor woondossier velden
                // hier moeten we namelijk ook onderscheid maken tussen niet meegegeven (behoud van gegevens) of leeg meegeven (wel wijzigen).
                if($groupname === 'free_field_contact' || $groupname === 'free_field_address' || $groupname === 'housing_file') {
                    $data[$groupname][$outputName] = $request->input($inputName);
                } else {
                    $data[$groupname][$outputName] = trim($request->input($inputName, ''));
                }
            }
        }

        $this->isVve = $data['contact']['is_vve'] === '1';

        $this->isPerson = $this->isVve
            || $data['contact']['organisation_name'] === '';

        $this->isOrganisation = !$this->isPerson;

        // Bij VvE-aanmeldingen is de persoon het hoofdcontact.
        // Ondersteun ook de oorspronkelijke contactgroepvelden voor contactpersonen.
        if ($this->isVve) {
            if (empty($data['contact']['group_name'])) {
                $data['contact']['group_name'] = $data['contact']['group_name_contactperson'];
            }

            if (empty($data['contact']['contact_group_ids'])) {
                $data['contact']['contact_group_ids'] = $data['contact']['contact_group_ids_contactperson'];
            }
        }

        // Sanitize

        $data['intake']['intake_id'] = $this->decryptValue($data['intake']['intake_id'], 'intake_id');
        $data['opportunity']['opportunity_id'] = $this->decryptValue($data['opportunity']['opportunity_id'], 'kans_id');
        $data['quotation_request']['quotation_request_id'] = $this->decryptValue($data['quotation_request']['quotation_request_id'], 'kansactie_id');

        $data['contact']['address_postal_code'] = strtoupper(str_replace(' ', '', $data['contact']['address_postal_code']));

        // Amount values with decimals. Remove thousand points first, than replace decimal comma with point. 1.234,56 => 1234.56
        // Treat empty decimalSeparator as comma
        if (!empty($data['general']['decimal_separator'])) {
            if (!in_array($data['general']['decimal_separator'], [',', '.'])) {
                $this->log('Ongeldige scheidingsteken: ' . $data['general']['decimal_separator'] . ' meegegeven. Default , (komma) gebruiken als scheidingsteken.');
            } else {
                $this->decimalSeparator = $data['general']['decimal_separator'];
                $this->log('Gebruikte scheidingsteken: ' . $this->decimalSeparator);
            }
        }


        $data['quotation_request']['quotation_amount'] = $this->sanitizeDecimals($data['quotation_request']['quotation_amount']);
        $data['quotation_request']['cost_adjustment'] = $this->sanitizeDecimals($data['quotation_request']['cost_adjustment']);
        $data['quotation_request']['award_amount'] = $this->sanitizeDecimals($data['quotation_request']['award_amount']);
        $data['quotation_request']['amount_determination'] = $this->sanitizeDecimals($data['quotation_request']['amount_determination']);

        $data['address_energy_consumption_gas']['proposed_variable_rate'] = $this->sanitizeDecimals($data['address_energy_consumption_gas']['proposed_variable_rate']);
        $data['address_energy_consumption_gas']['proposed_fixed_rate'] = $this->sanitizeDecimals($data['address_energy_consumption_gas']['proposed_fixed_rate']);
        $data['address_energy_consumption_gas']['total_variable_costs'] = $this->sanitizeDecimals($data['address_energy_consumption_gas']['total_variable_costs']);
        $data['address_energy_consumption_gas']['total_fixed_costs'] = $this->sanitizeDecimals($data['address_energy_consumption_gas']['total_fixed_costs']);

        $data['address_energy_consumption_electricity']['proposed_variable_rate_high'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['proposed_variable_rate_high']);
        $data['address_energy_consumption_electricity']['proposed_variable_rate_low'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['proposed_variable_rate_low']);
        $data['address_energy_consumption_electricity']['proposed_fixed_rate_high'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['proposed_fixed_rate_high']);
        $data['address_energy_consumption_electricity']['proposed_fixed_rate_low'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['proposed_fixed_rate_low']);
        $data['address_energy_consumption_electricity']['total_variable_costs_high'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['total_variable_costs_high']);
        $data['address_energy_consumption_electricity']['total_variable_costs_low'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['total_variable_costs_low']);
        $data['address_energy_consumption_electricity']['total_fixed_costs_high'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['total_fixed_costs_high']);
        $data['address_energy_consumption_electricity']['total_fixed_costs_low'] = $this->sanitizeDecimals($data['address_energy_consumption_electricity']['total_fixed_costs_low']);

        $data['participation']['participation_mutation_amount'] = $this->sanitizeDecimals($data['participation']['participation_mutation_amount']);

        if($data['order']['variable_price']) {
            $data['order']['variable_price'] = $this->sanitizeDecimals($data['order']['variable_price']);
        }

        if($data['housing_file']['amount_electricity']) {
            $data['housing_file']['amount_electricity'] = $this->sanitizeDecimals($data['housing_file']['amount_electricity']);
        }
        if($data['housing_file']['amount_gas']) {
            $data['housing_file']['amount_gas'] = $this->sanitizeDecimals($data['housing_file']['amount_gas']);
        }

        // Validatie op addressNummer (numeriek), indien nodig herstellen door evt. toevoeging eruit te halen.
        if(!isset($data['contact']['address_number']) || strlen($data['contact']['address_number']) == 0){
            $data['contact']['address_number'] = 0;
        }
        if(!is_numeric($data['contact']['address_number'])){
            $addressNumber = 0;
            $addressAddition = '';
            $teller = 1;
            $length = strlen($data['contact']['address_number']);
            while ($teller < $length) {

                if (!is_numeric(substr($data['contact']['address_number'], $teller, 1))) {
                    $addressNumber = substr($data['contact']['address_number'], 0, $teller);
                    $addressAddition = substr($data['contact']['address_number'], $teller) . $data['contact']['address_addition'];
                    break;
                }
                $teller++;
            }
            $data['contact']['address_number'] = $addressNumber;
            $data['contact']['address_addition'] = $addressAddition ;
        }

        $data['contact']['address_addition'] = str_replace(' ', '', $data['contact']['address_addition']);
        $data['contact']['address_addition'] = str_replace('-', '', $data['contact']['address_addition']);

        return $data;
    }

    protected function updateOrCreateContact(array $responsibleIds, array $data, ?array $dataFreeFieldContacts, Webform $webform)
    {
        $ownerAndResponsibleUser = null;
        if($responsibleIds['responsible_user_id']) {
            $ownerAndResponsibleUser = User::find($responsibleIds['responsible_user_id']);
            $this->log('Eigenaar contact : ' . $ownerAndResponsibleUser->id);
        }elseif($responsibleIds['responsible_team_id'] && Team::find($responsibleIds['responsible_team_id'])) {
            $ownerAndResponsibleUser = Team::find($responsibleIds['responsible_team_id'])->users->first();
            $this->log('Eigenaar contact ' . $ownerAndResponsibleUser->id . ' (1e van team : '
                . $responsibleIds['responsible_team_id'] . ')');
        }elseif(!empty($webform->responsible_user_id)) {
            $ownerAndResponsibleUser = User::find($webform->responsible_user_id);
            $this->log('Eigenaar contact (default webformulier) : ' . $ownerAndResponsibleUser->id);
        }elseif(!empty($webform->responsible_team_id) && Team::find($webform->responsible_team_id)) {
            $ownerAndResponsibleUser = Team::find($webform->responsible_team_id)->users->first();
            $this->log('Eigenaar contact (default webformulier) ' . $ownerAndResponsibleUser->id . ' (1e van team : '
                . $webform->responsible_team_id . ')');
        }
        Auth::setUser($ownerAndResponsibleUser);
        $this->log('Default Eigenaar contact verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);

        $this->log('Forceer nieuw contact : ' . $data['force_new_contact']);

        $this->contactActie = "???";

        // forceer nieuw contact
        if($data['force_new_contact'] == 1) {
            $contact = null;
            $this->contactActie = "NCG";
        // bepaal contact bij contact_nummer indien meegegeven
        } elseif ($data['number'] != '') {
            $contact = $this->getContactByNumber($data);
            if(!$contact) return null;
            $this->contactActie = "UPC";
        // bepaal contact bij adres en/of email
        } else {
            $contact = $this->getContactByAddressAndEmail($data);
        }

        if ($this->isVve && $this->contactActie === 'CCT') {
            $this->log('VvE-aanmelding: onzekere persoonsmatch, nieuw contact met controletaak aanmaken.');

            $contact = null;
            $this->contactActie = 'NCT';
        }

        $this->log('Actie: ' . $this->contactActie);
        if($contact){
            $this->log('Actie bij contact: ' . $contact->id);
        }

        if ($data['address_type_id'] != '') {
            try {
                $addressType = AddressType::get($data['address_type_id']);
                $addressTypeId = $data['address_type_id'];
                $this->log('Adres type ingesteld op: ' . $addressType->getName() . ' (' . $addressTypeId . ')');
            } catch (\Exception $e) {
                $addressTypeId = 'postal';
                $this->log('Ongeldige waarde in adres_type_id (' . $data['address_type_id'] . ') , default naar "Post"');
            }
        } else {
            $addressTypeId = 'postal';
            $this->log('Er is geen waarde voor adres type meegegeven, default naar "Post"');
        }

        if ($contact) {
            // Person of organisatie is gevonden, uitvoeren acties
            // contactActie = "UPC" -> update contact
            // contactActie = "NAT" -> Nieuw adres + taak
            // contactActie = "NET" -> Nieuw emailadres + taak
            // contactActie = "BCB" -> Bewoner contact bijwerken + taak
            // contactActie = "CCT" -> Controle contact taak
            switch($this->contactActie){
                case 'UPC' :
                    $contact = $this->updateContact(
                        $contact,
                        $data,
                        $dataFreeFieldContacts,
                        $ownerAndResponsibleUser
                    );

                    $this->addAddressToContact($data, $contact);

                    if (!$this->address && $contact->primaryAddress) {
                        $this->log(
                            'Geen adres postcode/huisnummer meegegeven, verder met primair adres bij contact met postcode/huisnummer: '
                            . $contact->primaryAddress->postal_code . ' '
                            . $contact->primaryAddress->number . '-'
                            . $contact->primaryAddress->addition
                        );
                        $this->address = $contact->primaryAddress;
                    }
//                    $this->addPhoneNumberToContact($data, $contact);
//                    $this->addContactNotesToContact($data, $contact);
//                    $this->addContactToGroup($data, $contact, $ownerAndResponsibleUser);
                    break;
                case 'NAT' :
                    $this->addAddressToContact($data, $contact);
                    $this->updatePrivacyAgreement($data, $contact);
                    $this->addPhoneNumberToContact($data, $contact);
                    $this->addContactNotesToContact($data, $contact);
                    $this->addContactToGroup($data, $contact, $ownerAndResponsibleUser);
                    if (!$this->isVve) {
                        $this->addContactToOccupations($data, $contact, $ownerAndResponsibleUser);
                    }
                    $note = "Webformulier " . $webform->name . ".\n\n";
                    $note .= "Nieuw adres toegevoegd aan contact " . $contact->full_name . " (".$contact->number.").\n";
                    $note .= "Adres type : " . AddressType::get($addressTypeId)->getName() . "\n";
                    $note .= "Voorletters : " . $data['initials'] . "\n";
                    $note .= "Voornaam : " . $data['first_name'] . "\n";
                    $note .= "Tussenvoegsel : " . $data['last_name_prefix'] . "\n";
                    $note .= "Achternaam : " . $data['last_name'] . "\n";
                    $note .= "Straat : " . $data['address_street'] . "\n";
                    $note .= "Nummer : " . $data['address_number'] . "\n";
                    $note .= "Toevoeging : " . $data['address_addition'] . "\n";
                    $note .= "Postcode : " . $data['address_postal_code'] . "\n";
                    $note .= "Plaats : " . $data['address_city'] . "\n";
                    $note .= "Landcode : " . $data['address_country_id'] . "\n";
                    $note .= "Controleer contactgegevens\n";
                    $this->addTaskCheckContact($responsibleIds, $contact, $webform, $note);
                    break;
                case 'NET' :
                    $this->addEmailToContact($data, $contact);
                    $this->updatePrivacyAgreement($data, $contact);
                    $this->addPhoneNumberToContact($data, $contact);
                    $this->addContactNotesToContact($data, $contact);
                    $this->addContactToGroup($data, $contact, $ownerAndResponsibleUser);
                    if (!$this->isVve) {
                        $this->addContactToOccupations($data, $contact, $ownerAndResponsibleUser);
                    }
                    $address = $contact->addresses()
                        ->where('postal_code', $data['address_postal_code'])
                        ->where('number', $data['address_number'])
                        ->where('addition', $data['address_addition'])
                        ->first();
                    if($address){
                        $this->log('Adres gevonden bij meegegeven postcode/huisnummer: ' . $data['address_postal_code'] . ' ' . $data['address_number'] . '-' . $data['address_addition']);
                        $this->address = $address;
                    } elseif ($contact->primaryAddress) {
                        $this->log('Geen adres postcode/huisnummer meegegeven of gevonden, verder met primair adres bij contact met postcode/huisnummer: ' . $contact->primaryAddress->postal_code . ' ' . $contact->primaryAddress->number . '-' . $contact->primaryAddress->addition );
                        $this->address = $contact->primaryAddress;
                    }
                    $note = "Webformulier " . $webform->name . ".\n\n";
                    $note .= "Nieuw e-mailadres  " . $data['email_address'] . " toegevoegd aan contact " . $contact->full_name . " (".$contact->number.").\n";
                    $note .= "Controleer contactgegevens\n";
                    $this->addTaskCheckContact($responsibleIds, $contact, $webform, $note);
                    break;
                case 'BCB' :
                    $contact = $this->updateContact($contact, $data, $dataFreeFieldContacts, $ownerAndResponsibleUser);
                    $this->addAddressToContact($data, $contact);
                    $address = $contact->addresses()
                        ->where('postal_code', $data['address_postal_code'])
                        ->where('number', $data['address_number'])
                        ->where('addition', $data['address_addition'])
                        ->first();
                    if($address){
                        $this->log('Adres gevonden bij meegegeven postcode/huisnummer: ' . $data['address_postal_code'] . ' ' . $data['address_number'] . '-' . $data['address_addition']);
                        $this->address = $address;
                    } elseif ($contact->primaryAddress) {
                        $this->log('Geen adres postcode/huisnummer meegegeven of gevonden, verder met primair adres bij contact met postcode/huisnummer: ' . $contact->primaryAddress->postal_code . ' ' . $contact->primaryAddress->number . '-' . $contact->primaryAddress->addition );
                        $this->address = $contact->primaryAddress;
                    }
                    $note = "Webformulier " . $webform->name . ".\n\n";
                    $note .= "Contact 'bewoner' " . $contact->full_name . " (".$contact->number.") bijgewerkt met gegevens uit webformulier.\n";
                    $note .= "Controleer contactgegevens\n";
                    $this->addTaskCheckContact($responsibleIds, $contact, $webform, $note);
                    break;
                case 'CCT' :
                    $note = "Webformulier " . $webform->name . ".\n\n";
                    $note .= "Gegevens contact met emailadres " . $data['email_address'] . " (".$contact->number.") gevonden bij op basis van e-mail maar zonder goede match op NAW.\n";
                    $note .= "Adres type : " . AddressType::get($addressTypeId)->getName() . "\n";
                    $note .= "Voorletters : " . $data['initials'] . "\n";
                    $note .= "Voornaam : " . $data['first_name'] . "\n";
                    $note .= "Tussenvoegsel : " . $data['last_name_prefix'] . "\n";
                    $note .= "Achternaam : " . $data['last_name'] . "\n";
                    $note .= "Straat : " . $data['address_street'] . "\n";
                    $note .= "Nummer : " . $data['address_number'] . "\n";
                    $note .= "Toevoeging : " . $data['address_addition'] . "\n";
                    $note .= "Postcode : " . $data['address_postal_code'] . "\n";
                    $note .= "Plaats : " . $data['address_city'] . "\n";
                    $note .= "Landcode : " . $data['address_country_id'] . "\n";
                    $note .= "Controleer contactgegevens\n";
                    $this->addTaskCheckContact($responsibleIds, $contact, $webform, $note);
                    break;
            }
        }

        if (!$contact) {
            // Person of organisatie is niet gevonden, uitvoeren acties
            // contactActie = "NC"  -> Nieuw contact
            // contactActie = "NCG" -> Nieuw contact geforceerd
            // contactActie = "NCT" -> Nieuw contact + taak
            if($this->contactActie == 'NCG'){
                $this->log('Geforceerd nieuw contact aanmaken');
            } else {
                $this->log('Geen enkel contact kunnen vinden op basis van meegegeven data, nieuw contact aanmaken.');
            }

            $contact = $this->addContact($data, $dataFreeFieldContacts, $ownerAndResponsibleUser);
            switch($this->contactActie){
                case 'NCG' :
                    $note = "Webformulier " . $webform->name . ".\n\n";
                    $note .= "Nieuw contact " . $contact->full_name . " (".$contact->number.") geforceerd aangemaakt zonder check op adres en/of emailadres bij bestaande contact(en).\n";
                    $note .= "Controleer contactgegevens\n";
                    $this->addTaskCheckContact($responsibleIds, $contact, $webform, $note);
                    break;
                case 'NCT' :
                    $note = "Webformulier " . $webform->name . ".\n\n";
                    if ($this->isVve) {
                        $note .= "Nieuw contact " . $contact->full_name . " (" . $contact->number . ") aangemaakt voor een VvE-aanmelding met een onzekere persoonsmatch.\n";
                    } else {
                        $note .= "Nieuw contact " . $contact->full_name . " (" . $contact->number . ") aangemaakt op adres wat al voorkomt bij bestaande contact(en).\n";
                    }
                    $note .= "Controleer contactgegevens\n";
                    $this->addTaskCheckContact($responsibleIds, $contact, $webform, $note);
                    break;
            }
        }

            if ($this->isVve && $contact) {
                $vveContact = $this->findOrCreateVveOrganisation($data, $contact);

                $data['occupation_contact_id'] = $vveContact->id;

                $this->addContactToOccupations(
                    $data,
                    $contact,
                    $ownerAndResponsibleUser
                );
            }

        return $contact;
    }

    protected function error(string $message, int $statusCode = 422)
    {
        throw new WebformException($message, $statusCode);
    }

    protected function getContactByNumber(array $dataContact)
    {
        $contact = null;
        if ($dataContact['number']) {

            $fetchContact = Contact::where('number', $dataContact['number']);
            if (!$fetchContact->exists()) {
                $this->error('Geen contact gevonden voor contact_nummer (' . $dataContact['number'] . ').');
            } elseif ($fetchContact->count() > 1) {
                $this->error("Meerdere contacten gevonden met nummer " . $dataContact['number'] . " gevonden.");
            } else {
                $contact = $fetchContact->first();
                $this->log("Contact met nummer " . $contact->number . " (" . $contact->full_name. ", id: " . $contact->id . ") gevonden.");
            }

        } else {
            $this->log('Er is geen kans_id meegegeven, kansactie bij kans niet aanmaken.');
        }
        return $contact;
    }

    protected function getContactByAddressAndEmail(array $data)
    {
        $contactTypeId = $this->isPerson ? 'person' : 'organisation';

        // Kijken of er een persoon gematcht kan worden op basis van adres (postcode, huisnummer en huisnummer toevoeging)
        if($data['address_postal_code'] && $data['address_number'] && isset($data['address_addition'])) {
            $this->log('Er zijn adres gegevens meegegeven');
            $contactAddressQuery = Contact::where('type_id', $contactTypeId)
                ->whereHas('addresses', function ($queryAddress) use ($data) {
                    $queryAddress->where('postal_code', $data['address_postal_code'])
                        ->where('number', $data['address_number'])
                        ->where('addition', $data['address_addition']);
                });
            // Niet gevonden op adres, check op email
            if ($contactAddressQuery->count() == 0) {
                $contactEmailQuery = Contact::where('type_id', $contactTypeId)
                    ->whereHas('emailAddresses', function ($queryEmail) use ($data) {
                        $queryEmail->where('email', $data['email_address']);
                    });
                // Gevonden op emailcontact. Adres bijwerken op 1e contact + taak.
                if ($contactEmailQuery->count() > 0) {
                    $this->log($contactEmailQuery->count() . ' contacten gevonden met emailadres '
                        . $data['email_address']);
                    if ($this->isPerson) {
                        $checkContactForBewoner = $contactEmailQuery->first();
                        if ($checkContactForBewoner && $checkContactForBewoner->person && str_contains(strtolower($checkContactForBewoner->person->last_name), 'bewoner')) {
                            $this->contactActie = "BCB";
                            $this->log('Contact "bewoner" gevonden op basis van emailadres, naam, adres en email bijwerken');
                            return $checkContactForBewoner;
                        }
                    }
                    // add address + taak
                    $this->contactActie = "NAT";
                    $this->log('Nieuw adres maken + taak ');
                    return $contactEmailQuery->first();
                } else {
                    // Niet gevonden dan aanmaken Nieuw contact
                    $this->log('Contact niet gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) of emailadres');
                    // add contact
                    $this->contactActie = "NC";
                    $this->log('Nieuw contact maken ');
                    return null;
                }
                // Gevonden op adres, check op specifiek contact of anders op email (niet bij organisatie)
            } else {

                if ($this->isPerson) {
                    $checkContactForBewoner = $contactAddressQuery->first();
                    if($checkContactForBewoner && str_contains( strtolower($checkContactForBewoner->person->last_name), 'bewoner') ){
                        $this->contactActie = "BCB";
                        $this->log('Contact "bewoner" gevonden op basis van adres, naam en email bijwerken');
                        return $checkContactForBewoner;
                    }
                }

                $this->log($contactAddressQuery->count() . ' contacten gevonden op adres: ' . $data['address_postal_code']
                    . ', '
                    . $data['address_number'] . $data['address_addition'] );
                $contactEmailQuery = clone($contactAddressQuery);
                $contactEmailQuery = $contactEmailQuery->whereHas('emailAddresses', function ($queryEmail) use ($data) {
                    $queryEmail->where('email', $data['email_address']);
                });
                $this->log('Aantal gevonden op adres en emailadres ' . $data['email_address'] . ' : ' . $contactEmailQuery->count());
                // Gevonden op adres maar niet op emailcontact. Check op voornaam + achternaam (of naam in geval van organisatie of expliciet alleen op achternaam)
                if ($contactEmailQuery->count() == 0) {
                    $contactNameQuery = clone($contactAddressQuery);
                    if($this->onlyCheckLastName){
                        $contactNameQuery = $contactNameQuery->whereHas('person', function ($queryName) use ($data) {
                            $queryName->where('last_name', 'like', $data['last_name']);
                        });
                        $naamForLog = 'achternaam ' . $data['last_name'];
                        $this->log('Check op persoon achternaam ?');
                    } else if ($this->isOrganisation) {
                        $contactNameQuery = $contactNameQuery->whereHas('organisation', function ($queryName) use ($data) {
                            $queryName->where('name', 'like', $data['organisation_name']);
                        });
                        $naamForLog = 'organisatienaam ' . $data['organisation_name'];
                        $this->log('Check op organisatie naam ?');
                    }else{
                        $contactNameQuery = $contactNameQuery->whereHas('person', function ($queryName) use ($data) {
                            $queryName->where('first_name', $data['first_name'])
                                ->where('last_name', $data['last_name']);
                        });
                        $naamForLog = 'naam ' . $data['first_name'] . ' ' . $data['last_name'];
                        $this->log('Check op persoon naam ?');
                    }
                    // Gevonden op adres, niet op emailcontact. Wel op voornaam + achternaam (of naam in geval van organisatie of expliciet alleen achternaam).
                    if ($contactNameQuery->count() > 0) {
                        $this->log($contactNameQuery->count() . ' contacten gevonden op adres: ' . $data['address_postal_code']
                            . $data['address_number'] . $data['address_addition'] . ' en ' . $naamForLog);
                        // add emailaddress + taak
                        if($data['email_address'] && $data['email_address'] != ''){
                            $this->log('Nieuw emailadres toevoegen + taak ');
                            $this->contactActie = "NET";
                        } else {
                            $this->contactActie = "UPC";
                        }
                        return $contactNameQuery->first();
                    } else {
                        // Gevonden op adres, niet op emailcontact en niet op naam (voornaam + achternaam).
                        // Indien geen organisatie en niet expliciet op achternaam: check met voorletter + achternaam
                        if ($this->isPerson && !$this->onlyCheckLastName) {
                            $contactNameInitialsQuery = clone($contactAddressQuery);
                            if (!empty($data['initials']) ) {
                                $contactNameInitialsQuery = $contactNameInitialsQuery->whereHas('person', function ($queryNameInitials) use ($data) {
                                    $queryNameInitials->where('initials', $data['initials'])
                                        ->where('last_name', $data['last_name']);
                                });
                            } else {
                                $contactNameInitialsQuery = $contactNameInitialsQuery->whereHas('person', function ($queryNameInitials) use ($data) {
                                    $queryNameInitials->where('first_name', 'like', substr($data['first_name'], 0, 1) . '%')
                                        ->where('last_name', $data['last_name']);
                                });
                            }
                            // Gevonden op adres, niet op emailcontact en niet op voornaam + achternaam. Wel op initial(s).
                            if ($contactNameInitialsQuery->count() > 0) {
                                $this->log($contactNameInitialsQuery->count() . ' contacten gevonden op adres: ' . $data['address_postal_code']
                                    . $data['address_number'] . $data['address_addition'] . ' en achternaam '
                                    . $data['last_name'] . ( !empty($data['initials']) ? ' en voorletters: ' . $data['initials'] :  ' en voorletter voornaam: ' . substr($data['first_name'], 0, 1) ) );
                                // add emailaddress + taak
                                if($data['email_address'] && $data['email_address'] != ''){
                                    $this->log('Nieuw emailadres toevoegen + taak ');
                                    $this->contactActie = "NET";
                                } else {
                                    $this->contactActie = "UPC";
                                }
                                return $contactNameInitialsQuery->first();
                            } else {
                                // Persoon Gevonden op adres maar niet op email of naam.
                                $this->log('Contact (persoon) gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) maar niet op emailadres of naam');
                                // add contact + taak
                                $this->contactActie = "NCT";
                                $this->log('Nieuw contact maken + taak');
                                return null;
                            }
                        } else {
                            if($this->onlyCheckLastName){
                                // Organisatie Gevonden op adres maar niet op email of naam.
                                $this->log('Contact gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) maar niet op emailadres of achternaam');
                            } else if ($this->isOrganisation) {
                                // Organisatie Gevonden op adres maar niet op email of naam.
                                $this->log('Contact (organisatie) gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) maar niet op emailadres of naam');
                            } else {
                                // Gevonden op adres maar niet op email of naam, maar hier zouden we nooit moeten komen als het goed is.
                                $this->log('Contact gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) maar niet op emailadres of naam');
                            }
                            // add contact + taak
                            $this->contactActie = "NCT";
                            $this->log('Nieuw contact maken + taak');
                            return null;
                        }
                    }

                    // Ook gevonden op email. Check op voornaam + achternaam (of naam in geval van organisatie of expliciet alleen op achternaam)
                } else {
                    $contactNameQuery = clone($contactEmailQuery);
                    if($this->onlyCheckLastName) {
                        $contactNameQuery = $contactNameQuery->whereHas('person', function ($queryName) use ($data) {
                            $queryName->where('last_name', $data['last_name']);
                        });
                        $naamForLog = 'achternaam ' . $data['last_name'];
                    } else if ($this->isOrganisation) {
                        $contactNameQuery = $contactNameQuery->whereHas('organisation', function ($queryName) use ($data) {
                            $queryName->where('name', 'like', $data['organisation_name']);
                        });
                        $naamForLog = 'organisatienaam ' . $data['organisation_name'];
                    } else {
                        $contactNameQuery = $contactNameQuery->whereHas('person', function ($queryName) use ($data) {
                            $queryName->where('first_name', $data['first_name'])
                                ->where('last_name', $data['last_name']);
                        });
                        $naamForLog = 'naam ' . $data['first_name'] . ' ' . $data['last_name'];
                    }
                    // Gevonden op adres, emailcontact en naam (voornaam + achternaam).
                    if ($contactNameQuery->count() > 0) {
                        $this->log($contactNameQuery->count() . ' contacten gevonden op adres: ' . $data['address_postal_code']
                            . ', '
                            . $data['address_number'] . $data['address_addition'] . ' en emailadres ' . $data['email_address'] .
                            ' en ' . $naamForLog);
                        // geen actie inzake contact, adres en/of email
                        $this->contactActie = "UPC";
                        return $contactNameQuery->first();
                    } else {
                        // Gevonden op adres en emailcontact, niet op naam (voornaam + achternaam).
                        // Indien geen organisatie en niet expliciet op achternaam: check met voorletter + achternaam
                        if ($this->isPerson && !$this->onlyCheckLastName) {
                            $contactNameInitialsQuery = clone($contactEmailQuery);
                            if (!empty($data['initials']) ) {
                                $contactNameInitialsQuery = $contactNameInitialsQuery->whereHas('person', function ($queryNameInitials) use ($data) {
                                    $queryNameInitials->where('initials', $data['initials'])
                                        ->where('last_name', $data['last_name']);
                                });
                            } else {
                                $contactNameInitialsQuery = $contactNameInitialsQuery->whereHas('person', function ($queryNameInitials) use ($data) {
                                    $queryNameInitials->where('first_name', 'like', substr($data['first_name'], 0, 1) . '%')
                                        ->where('last_name', $data['last_name']);
                                });
                            }
                            // Gevonden op adres en emailcontact, niet op voornaam + achternaam. Wel op initial(s).
                            if ($contactNameInitialsQuery->count() > 0) {
                                $this->log($contactNameInitialsQuery->count() . ' contacten gevonden op adres: ' . $data['address_postal_code']
                                    . $data['address_number'] . $data['address_addition']. ' en emailadres ' . $data['email_address'] . ' en achternaam '
                                    . $data['last_name'] . ( !empty($data['initials']) ? ' en voorletters: ' . $data['initials'] :  ' en voorletter voornaam :' . substr($data['first_name'], 0, 1) ) );
                                $this->contactActie = "UPC";
                                return $contactNameInitialsQuery->first();
                            } else {
                                // Persoon Gevonden op adres en email, maar niet op naam.
                                $this->log('Contact (persoon) gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) en emailadres maar niet op naam met initials');
                                // add contact + taak
                                $this->contactActie = "NCT";
                                $this->log('Nieuw contact maken + taak');
                                return null;
                            }
                        } else {
                            if($this->onlyCheckLastName){
                                // Organisatie Gevonden op adres maar niet op email of naam.
                                $this->log('Contact gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) en emailadres maar niet op achternaam');
                            } else if ($this->isOrganisation) {
                                // Organisatie Gevonden op adres maar niet op email of naam.
                                $this->log('Contact (organisatie) gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) en emailadres maar niet op naam');
                            } else {
                                // Gevonden op adres maar niet op email of naam, maar hier zouden we nooit moeten komen als het goed is.
                                $this->log('Contact gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) en emailadres maar niet op naam');
                            }
                            // add contact + taak
                            $this->contactActie = "NCT";
                            $this->log('Nieuw contact maken + taak');
                            return null;
                        }

                    }
                    return null;

                }

            }
            // Geen adres opgegeven, check op naam en email
        }else{
            return $this->getContactByNameAndEmail($data);
        }
        return null;
    }

    protected function getContactByNameAndEmail(array $data)
    {
        // Kijken of er een persoon gematcht kan worden op basis van naam en email
        // Indien alleen op achternaam
        if($this->onlyCheckLastName) {
            $person = Person::where('last_name', $data['last_name'])
                ->whereHas('contact', function ($query) use ($data) {
                    $query->whereHas('emailAddresses', function ($query) use ($data) {
                        $query->where('email', $data['email_address']);
                    });
                })
                ->first();
        } else {
            $person = Person::where('first_name', $data['first_name'])
                ->where('last_name', $data['last_name'])
                ->whereHas('contact', function ($query) use ($data) {
                    $query->whereHas('emailAddresses', function ($query) use ($data) {
                        $query->where('email', $data['email_address']);
                    });
                })
                ->first();
        }

        if ($person) {
            if($this->onlyCheckLastName) {
                $this->log('Persoon ' . $person->contact->full_name . ' gevonden op basis van achternaam en emailadres');
            } else {
                $this->log('Persoon ' . $person->contact->full_name . ' gevonden op basis van naam en emailadres');
            }
            // Geen taak nodig
            $this->contactActie = "UPC";
            return $person->contact;
        } else {
            // Kijken of er een persoon gematcht kan worden op basis van alleen email
            $person = Person::whereHas('contact', function ($query) use ($data) {
                $query->whereHas('emailAddresses', function ($query) use ($data) {
                    $query->where('email', $data['email_address']);
                });
            });
            $this->log('Contacten gevonden op emailadres ' . $data['email_address'] . ': ' . $person->count());
            // Gevonden op email contact.
            if ($person->count() > 0) {
                $this->log($person->count() . ' contact gevonden op emailadres ' . $data['email_address']);
                $checkContactForBewoner = $person->first()->contact;
                if ($checkContactForBewoner && $checkContactForBewoner->person && str_contains(strtolower($checkContactForBewoner->person->last_name), 'bewoner')) {
                    $this->contactActie = "BCB";
                    $this->log('Contact "bewoner" gevonden op basis van emailadres, naam en email bijwerken');
                    return $checkContactForBewoner;
                }
                // Controle contact taak
                $this->contactActie = "CCT";
                return $person->first()->contact;
                // meer dan 1 gevonden op email contact.
            } else {
                // Ook niet gevonden op alleen email contact.
                $this->log('Contact niet gevonden op basis van adres (postcode, huisnummer en huisnummer toevoeging) en niet op basis van emailadres');
                // add contact + taak
                $this->contactActie = "NC";
                $this->log('Nieuw contact maken');
                return null;
            }
            return null;


            $this->log('Geen persoon gevonden op basis van naam en emailadres');
        }

        // Er is geen persoon gevonden op basis van naam en email, kijken of er een organisatie matcht
        $organisation = Organisation::where('name', $data['organisation_name'])
            ->whereHas('contact', function ($query) use ($data) {
                $query->whereHas('emailAddresses', function ($query) use ($data) {
                    $query->where('email', $data['email_address']);
                });
            })
            ->first();

        if ($organisation) {
            $this->log('Organisatie ' . $organisation->contact->full_name . ' gevonden op basis van naam en emailadres');
            // Geen taak nodig
            $this->contactActie = "UPC";
            return $organisation->contact;
        } else {
            $this->log('Geen organisatie gevonden op basis van naam en emailadres');
        }

        // Nieuw contact + taak
        $this->contactActie = "NCT";
        return null;
    }

    /**
     * @param array $data
     * @param $contact
     * @throws WebformException
     */
    protected function addAddressToContact(array $data, $contact)
    {
        if ($data['address_number'] && $data['address_postal_code']) {
            $this->log('Er is een huisnummer en postcode meegegeven; kijken of deze al bestaat.');
            // Er is voldoende adres data meegegeven om een adres te kunnen maken

            $address = $contact->addresses()
                ->where('postal_code', $data['address_postal_code'])
                ->where('number', $data['address_number'])
                ->where('addition', $data['address_addition'])
                ->first();
            // Adres met deze gegevens bestaat nog niet
            if (!$address) {
                // Adres toevoegen met binnenkomende type of anders default "postadres"
                $this->log('Er bestaat nog geen adres met dit huisnummer en postcode; adres aanmaken');

                // Validatie op addresstype
                if ($data['address_type_id'] != '') {
                    try {
                        $addressType = AddressType::get($data['address_type_id']);
                        $addressTypeId = $data['address_type_id'];
                        $this->log('Adres type ingesteld op: ' . $addressType->getName() . ' (' . $addressTypeId . ')');
                    } catch (\Exception $e) {
                        $addressTypeId = 'postal';
                        $this->log('Ongeldige waarde in adres_type_id (' . $data['address_type_id'] . ') , default naar "Post"');
                    }
                } else {
                    $addressTypeId = 'postal';
                    $this->log('Er is geen waarde voor adres type meegegeven, default naar "Post"');
                }

                // Validatie op countrycode
                if ($data['address_country_id'] != '') {
                    $country = Country::find($data['address_country_id']);
                    if (!$country) $this->error('Ongeldige waarde in adres_land_id');
                    $countryCode = $country->id;
                } else {
                    $countryCode = null;
                }

                //if street or city not set we ask lvbag for the details when postalcode and number are set.
                if($data['address_postal_code'] != "" && $data['address_number'] != "" && ($data['address_street'] == "" || $data['address_city'])) {
                    // Convert array to Request because the Controller function allready made and requires a request
                    $request = new Request();
                    $request->replace([
                        'postalCode' => $data['address_postal_code'],
                        'number' => $data['address_number'],
                    ]);

                    $AddressController = app(AddressController::class);
                    $getLvbagAddress = $AddressController->getLvbagAddress($request);

                    $street = $getLvbagAddress['street'] ?? null;
                    $city   = $getLvbagAddress['city'] ?? null;

                    if (!empty($street) && !empty($city)) {
                        $data['address_street'] = $street;
                        $data['address_city']   = $city;
                        $this->log(
                            'Bij postcode ' . $data['address_postal_code'] .
                            ' en huisnummer ' . $data['address_number'] .
                            ' straat en plaats automatisch bepaald via LvBag: ' .
                            $street . ' | ' . $city . '.'
                        );
                    } else {
                        $this->log(
                            'Straat/Woonplaats kon niet automatisch bepaald worden bij postcode ' .
                            $data['address_postal_code'] . ' en huisnummer ' .
                            $data['address_number'] . '.'
                        );
                    }

                }

                $address = Address::create([
                    'contact_id' => $contact->id,
                    'type_id' => $addressTypeId,
                    'street' => $data['address_street'],
                    'number' => $data['address_number'],
                    'city' => $data['address_city'],
                    'postal_code' => $data['address_postal_code'],
                    'country_id' => $countryCode,
                    'addition' => $data['address_addition'],
                    'ean_electricity' => $data['ean_electricity'],
                ]);
                $this->log('Adres aangemaakt met id ' . $address->id);
            } else {
                $this->log('Er bestaat al een adres met dit huisnummer en postcode; adres niet aanmaken');
            }

            // Address opslaan in controller, aan dit address worden eventuele andere gegevens gekoppeld die op address niveau moeten worden gekoppeld.
            $this->address = $address;
        } else {
            $this->log('Er is geen huisnummer of postcode meegegeven; adres niet aanmaken');
        }
    }

    /**
     * @param array $data
     * @param $contact
     */
    protected function addPhoneNumberToContact(array $data, $contact)
    {
        if ($data['phone_number']) {
            $this->log('Er is een telefoonnummer meegegeven; kijken of deze al bestaat.');
            // Er is voldoende adres data meegegeven om een telefoonnummer te kunnen maken
            if (!$contact->phoneNumbers()
                ->where('number', $data['phone_number'])
                ->exists()) {
                // Telefoonnummer met deze gegevens bestaat nog niet, telefoonnummer toevoegen met type "prive"
                $this->log('Er bestaat nog geen telefoonnummer met dit nummer; telefoonnummer aanmaken');
                $phoneNumber = PhoneNumber::create([
                    'contact_id' => $contact->id,
                    'type_id' => 'home',
                    'number' => $data['phone_number'],
                ]);
                $this->log('Telefoonnummer aangemaakt met id ' . $phoneNumber->id);
            } else {
                $this->log('Er bestaat al een telefoonnummer met dit nummer; telefoonnummer niet aanmaken');
            }
        } else {
            $this->log('Er is geen telefoonnummer meegegeven; telefoonnummer niet aanmaken');
        }
    }

    protected function addEmailToContact(array $data, $contact)
    {
        if ($data['email_address']) {
            $this->log('Er is een emailadres meegegeven; kijken of deze al bestaat.');
            // Er is voldoende email data meegegeven om een emailadres te kunnen maken
            if (!$contact->emailAddresses()
                ->where('email', $data['email_address'])
                ->exists()) {
                // Emailadres met deze gegevens bestaat nog niet, eailadres toevoegen met type "prive"
                $this->log('Er bestaat nog geen emailadres met dit adres; emailadres aanmaken');
                $emailaddress = EmailAddress::create([
                    'contact_id' => $contact->id,
                    'type_id' => 'home',
                    'email' => $data['email_address'],
                ]);
                $this->log('Emailadres aangemaakt met id ' . $emailaddress->id);
            } else {
                $this->log('Er bestaat al een emailadres met dit adres; emailadres niet adres');
            }
        } else {
            $this->log('Er is geen emailadres meegegeven; emailadres niet aanmaken');
        }
    }

    /**
     * @param array $data
     * @param $contact
     */
    protected function addContactNotesToContact(array $data, $contact)
    {
        if ($data['contact_notes']) {
            $contactNote = ContactNote::create([
                'contact_id' => $contact->id,
                'note' => $data['contact_notes'],
            ]);
            $this->log('Contactopmerking aangemaakt met id ' . $contactNote->id . ' voor contact ' . $contact->full_name . '(' . $contact->id . ')');
        }
    }

    protected function log(string $text)
    {
        $this->logs[] = $text;
    }

    protected function findOrCreateVveOrganisation(
        array $data,
        Contact $personContact
    ): Contact {
        $organisationName = trim($data['organisation_name']);

        // Zoek bestaande organisaties op naam.
        $organisations = Organisation::where('name', $organisationName)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($organisations->isNotEmpty()) {
            $organisation = $organisations->first();

            $this->log(
                'Bestaande VvE ' . $organisationName .
                ' gevonden met organisatie-id ' . $organisation->id . '.'
            );

            if ($organisations->count() > 1) {
                $note = "Webformulier " . $this->webform->name . ".\n\n";
                $note .= "Bij VvE-aanmelding zijn meerdere organisaties gevonden met de naam '" . $organisationName . "'.\n";
                $note .= "Aantal gevonden organisaties: " . $organisations->count() . ".\n";
                $note .= "Voorlopig gekozen organisatie-id: " . $organisation->id . ".\n";
                $note .= "Gekoppeld VvE-lid: " . $personContact->full_name . " (" . $personContact->number . ").\n\n";
                $note .= "Controleer of het VvE-lid aan de juiste organisatie is gekoppeld.\n";

                $this->addTaskCheckContact(
                    $this->responsibleIds,
                    $personContact,
                    $this->webform,
                    $note
                );

                $this->log(
                    'Meerdere VvE-organisaties gevonden met naam ' .
                    $organisationName . '. Controletaak aangemaakt.'
                );
            }

            return Contact::findOrFail($organisation->contact_id);
        }

        // Geen bestaande VvE gevonden: nieuwe organisatie aanmaken.
        $organisationContact = Contact::create([
            'type_id' => 'organisation',
            'status_id' => 'webform',
            'created_with' => 'webform',
            'owner_id' => $personContact->owner_id,
        ]);

        $organisation = Organisation::create([
            'contact_id' => $organisationContact->id,
            'name' => $organisationName,
            'statutory_name' => '',
        ]);

        // Het adres van de persoon en dat van de VvE krijgen afzonderlijke
        // adresrecords (met verschillende ID's), ook al zijn de gegevens gelijk.
        // Bewaar daarom $this->address: deze verwijst naar het adres van de persoon
        $personAddress = $this->address;

        $this->addAddressToContact($data, $organisationContact);

        // Herstel het adres van de persoon na het toevoegen van het VvE-adres.
        // Deze wordt later wellicht nog gebruikt voor onder andere intake en woondossier.
        $this->address = $personAddress;

        $this->addEmailToContact($data, $organisationContact);
        $this->addPhoneNumberToContact($data, $organisationContact);

        $this->log(
            'Nieuwe VvE ' . $organisationName .
            ' aangemaakt met organisatie-id ' . $organisation->id .
            ' en contact-id ' . $organisationContact->id . '.'
        );

        return $organisationContact;
    }

    protected function addContact(array $data, ?array $dataFreeFieldContacts, User $ownerAndResponsibleUser)
    {
        $this->newContactCreated = false;

        $ownerAndResponsibleUser->occupation = '@webform-update@';
        Auth::setUser($ownerAndResponsibleUser);
        $this->log('Contact verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);

        // Functie voor afvangen ongeldige waarden in title_id
        $titleValidator = function ($titleId) {
            if ($titleId != '') {
                $title = Title::find($titleId);
                if (!$title) $this->error('Ongeldige waarde in titel_id');
                return $title->id;
            }
            return null;
        };

        $isCollectMandate = (bool)$data['is_collect_mandate'];
        if($isCollectMandate){
            if($data['collect_mandate_code'] == '') {
                $data['collect_mandate_code'] = '';
            }
            if($data['collect_mandate_signature_date'] == '') {
                $data['collect_mandate_signature_date'] = Carbon::now();
            }
            if($data['collect_mandate_first_run_date'] == '') {
                $data['collect_mandate_first_run_date'] = Carbon::now()->addMonth()->startOfMonth();
            }
            if($data['collect_mandate_collection_schema'] == '') {
                $data['collect_mandate_collection_schema'] = 'core';
            }
        }

        if ($this->isOrganisation) {
            $this->log('Er is een organisatienaam meegegeven; organisatie aanmaken.');

            $iban = $this->checkIban($data['iban'], 'organisatie.');
            $contactOrganisation = Contact::create([
                'type_id' => 'organisation',
                'status_id' => 'webform',
                'created_with' => 'webform',
                'iban' => $iban,
                'iban_attn' => $data['iban_attn'],
                'did_agree_avg' => (bool)$data['did_agree_avg'],
                'date_did_agree_avg' => $data['date_did_agree_avg'] ? Carbon::make($data['date_did_agree_avg']): null,
                'is_collect_mandate' => $isCollectMandate,
                'collect_mandate_code' => $isCollectMandate ? $data['collect_mandate_code'] : '',
                'collect_mandate_signature_date' => $isCollectMandate ? Carbon::make($data['collect_mandate_signature_date']): null,
                'collect_mandate_first_run_date' => $isCollectMandate ? Carbon::make($data['collect_mandate_first_run_date']): null,
                'collect_mandate_collection_schema' => $isCollectMandate ? 'core' : '',
                'owner_id' => $ownerAndResponsibleUser->id,
            ]);
            $this->newContactCreated = true;

            $organisation = Organisation::create([
                'contact_id' => $contactOrganisation->id,
                'name' => $data['organisation_name'],
                'statutory_name' => '',
                'website' => $data['website'],
                'chamber_of_commerce_number' => $data['chamber_of_commerce_number'],
                'vat_number' => $data['vat_number'],
            ]);
            $this->log('Organisatie met id ' . $organisation->id . ' aangemaakt.');

            if ($data['first_name'] || $data['last_name']) {
                $contactPerson = Contact::create([
                    'type_id' => 'person',
                    'status_id' => 'webform',
                    'created_with' => 'webform',
                    'owner_id' => $ownerAndResponsibleUser->id,
                ]);
                $this->log('Contactpersoon met id ' . $contactPerson->id . ' aangemaakt.');

                $person = Person::create([
                    'contact_id' => $contactPerson->id,
                    'title_id' => $titleValidator($data['title_id']),
                    'initials' => $data['initials'],
                    'first_name' => $data['first_name'],
                    'last_name' => $data['last_name'],
                    'last_name_prefix' => $data['last_name_prefix'],
                    'organisation_id' => $organisation->id,
                    'date_of_birth' => $data['date_of_birth'] ?: null,
                ]);

                $occupationId = null;
                if (!empty($data['occupation_id'])) {
                    $occupationId = Occupation::whereKey($data['occupation_id'])->value('id');
                }
                if (!$occupationId) {
                    $occupationId = Occupation::where(
                        'primary_occupation',
                        'Medewerker'
                    )->value('id');
                }

                if(!$occupationId){
                    $this->log('Verbinding type kon niet bepaald worden, geen verbinding gemaakt.');
                } else {
                    OccupationContact::create([
                        'occupation_id' => $occupationId,
                        'primary_contact_id' => $organisation->contact_id,
                        'contact_id' => $person->contact_id,
                        'primary' => true,
                    ]);
                }

                // Overige gegevens aan person hangen
                $this->addEmailToContact($data, $contactPerson);
                $this->addContactToGroupContactperson($data, $contactPerson, $ownerAndResponsibleUser);
                if (!$this->isVve) {
                    $this->addContactToOccupations($data, $contactPerson, $ownerAndResponsibleUser);
                }
                $this->log('Persoon met id ' . $person->id
                    . ' aangemaakt en gekoppeld aan organisatie als medewerker.');

            }

            // Overige gegevens aan organisation hangen
            $this->addAddressToContact($data, $contactOrganisation);
            $this->addEmailToContact($data, $contactOrganisation);
            $this->addPhoneNumberToContact($data, $contactOrganisation);
            $this->addContactNotesToContact($data, $contactOrganisation);
            $this->addContactToGroup($data, $contactOrganisation, $ownerAndResponsibleUser);

            //freeFieldsFieldRecords updaten
            $tableId = FreeFieldsTable::where('table', 'contacts')->first()->id;
            $this->setFreeFieldsFieldRecords($contactOrganisation, $dataFreeFieldContacts, $tableId);


            return $contactOrganisation;
        }

        // Hoofdcontact is een persoon (ook bij een VvE-aanmelding).
        $this->log('Hoofdcontact is een persoon; persoon aanmaken.');

        $lastName = $data['last_name'];
        if (!$lastName) {
            $emailParts = explode('@', $data['email_address']);
            $lastName = $emailParts[0];
            if ($lastName) {
                $this->log('Geen achternaam meegegeven, achternaam ' . $lastName . ' uit emailadres gehaald.');
            } else {
                $this->log('Geen achternaam meegegeven, ook geen achternaam uit emailadres kunnen halen.');
            }
        }

        if (!$data['first_name'] && !$lastName) {
            $this->error('Geen voornaam en geen achternaam. Nieuw contact kan niet aangemaakt worden.');
        }

        $iban = $this->checkIban($data['iban'], 'persoon.');
        $contactNew = Contact::create([
            'type_id' => 'person',
            'status_id' => 'webform',
            'created_with' => 'webform',
            'iban' => $iban,
            'iban_attn' => $data['iban_attn'],
            'did_agree_avg' => (bool)$data['did_agree_avg'],
            'date_did_agree_avg' => $data['date_did_agree_avg'] ? Carbon::make($data['date_did_agree_avg']): null,
            'is_collect_mandate' => (bool)$data['is_collect_mandate'],
            'collect_mandate_code' => $data['is_collect_mandate'] ? $data['collect_mandate_code'] : '',
            'collect_mandate_signature_date' => $data['is_collect_mandate'] ? Carbon::make($data['collect_mandate_signature_date']): null,
            'collect_mandate_first_run_date' => $data['is_collect_mandate'] ? Carbon::make($data['collect_mandate_first_run_date']): null,
            'collect_mandate_collection_schema' => $data['is_collect_mandate'] ? 'core' : '',
            'owner_id' => $ownerAndResponsibleUser->id,
        ]);
        $this->log('Contact met id ' . $contactNew->id . ' aangemaakt.');
        $this->newContactCreated = true;

        $lastName = $data['last_name'];
        if (!$lastName) {
            $emailParts = explode('@', $data['email_address']);
            $lastName = $emailParts[0];
            if ($lastName) $this->log('Geen achternaam meegegeven, achternaam ' . $lastName . ' uit emailadres gehaald.');
            else $this->log('Geen achternaam meegegeven, ook geen achternaam uit emailadres kunnen halen.');
        }
        $person = Person::create([
            'contact_id' => $contactNew->id,
            'title_id' => $titleValidator($data['title_id']),
            'initials' => $data['initials'],
            'first_name' => $data['first_name'],
            'last_name' => $lastName,
            'last_name_prefix' => $data['last_name_prefix'],
            'date_of_birth' => $data['date_of_birth'] ?: null,
        ]);
        $this->log('Persoon met id ' . $person->id . ' aangemaakt.');

        // contact opnieuw ophalen tbv contactwijzigingen via PersonObserver
        $contact = Contact::find($contactNew->id);

        // Overige gegevens aan persoon hangen
        $this->addAddressToContact($data, $contact);
        $this->addEmailToContact($data, $contact);
        $this->addPhoneNumberToContact($data, $contact);
        $this->addContactNotesToContact($data, $contact);
        $this->addContactToGroup($data, $contact, $ownerAndResponsibleUser);
        if (!$this->isVve) {
            $this->addContactToOccupations($data, $contact, $ownerAndResponsibleUser);
        }

        // Indien contact bijlage url meegegeven deze als document opslaan
        if($data['contact_attachment']){
            $this->addAttachment(
                description: 'Contact bijlage',
                documentCreatedFromCodeRef: 'contact',
                contactId: $contact->id,
                opportunityId: null,
                intakeId: null,
                campaignId: null,
                quotationRequestId: null,
                attachmentUrl: $data['contact_attachment']
            );
        }
        if($data['contact_attachment_2']){
            $this->addAttachment(
                description: 'Contact bijlage',
                documentCreatedFromCodeRef: 'contact',
                contactId: $contact->id,
                opportunityId: null,
                intakeId: null,
                campaignId: null,
                quotationRequestId: null,
                attachmentUrl: $data['contact_attachment_2']
            );
        }
        if($data['contact_attachment_3']){
            $this->addAttachment(
                description: 'Contact bijlage',
                documentCreatedFromCodeRef: 'contact',
                contactId: $contact->id,
                opportunityId: null,
                intakeId: null,
                campaignId: null,
                quotationRequestId: null,
                attachmentUrl: $data['contact_attachment_3']
            );
        }

        //freeFieldsFieldRecords aanmaken
        $tableId = FreeFieldsTable::where('table', 'contacts')->first()->id;
        $this->setFreeFieldsFieldRecords($contact, $dataFreeFieldContacts, $tableId);

        return $contact;
    }

    /**
     * Akkoord privacybeleid vastleggen bij een bestaand contact dat niet via updateContact() wordt bijgewerkt (NAT/NET).
     * Alleen als akkoord_privacybeleid = 1 is meegestuurd; leeg of 0 laat het bestaande akkoord ongemoeid.
     */
    protected function updatePrivacyAgreement(array $data, Contact $contact): void
    {
        if (!$data['did_agree_avg']) {
            return;
        }
        if ($contact->did_agree_avg) {
            $this->log('Akkoord privacybeleid was al vastgelegd bij contact ' . $contact->id . '; niet gewijzigd.');
            return;
        }

        $contact->update([
            'did_agree_avg' => true,
            'date_did_agree_avg' => $data['date_did_agree_avg'] ? Carbon::make($data['date_did_agree_avg']) : Carbon::now(),
            'updated_with' => 'webform',
        ]);
        $this->log('Akkoord privacybeleid bijgewerkt bij contact ' . $contact->id . '.');
    }

    protected function updateContact(Contact $contact, array $data, ?array $dataFreeFieldContacts, User $ownerAndResponsibleUser)
    {
        $ownerAndResponsibleUser->occupation = '@webform-update@';
        Auth::setUser($ownerAndResponsibleUser);
        $this->log('Contact verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);

        // Functie voor afvangen ongeldige waarden in title_id
        $titleValidator = function ($titleId) {
            if ($titleId != '') {
                $title = Title::find($titleId);
                if (!$title) $this->error('Ongeldige waarde in titel_id');
                return $title->id;
            }
            return null;
        };

        $isCollectMandate = false;
        if($data['is_collect_mandate']) {
            $isCollectMandate = (bool)$data['is_collect_mandate'];
            if ($isCollectMandate) {
                if ($data['collect_mandate_signature_date'] == '') {
                    $data['collect_mandate_signature_date'] = Carbon::now();
                }
                if ($data['collect_mandate_first_run_date'] == '') {
                    $data['collect_mandate_first_run_date'] = Carbon::now()->addMonth()->startOfMonth();
                }
                if ($data['collect_mandate_collection_schema'] == '') {
                    $data['collect_mandate_collection_schema'] = 'core';
                }
            }
        }

        if ($this->isOrganisation) {
            $this->log('Er is een organisatienaam meegegeven; organisatie bijwerken.');

            $contactUpdateArray = [];

            if($data['did_agree_avg']){
                $contactUpdateArray['did_agree_avg'] = (bool)$data['did_agree_avg'];
            }
            if($data['date_did_agree_avg']){
                $contactUpdateArray['date_did_agree_avg'] = Carbon::make($data['date_did_agree_avg']);
            }
            if($data['is_collect_mandate']){
                $contactUpdateArray['is_collect_mandate'] = $isCollectMandate;
                $contactUpdateArray['collect_mandate_code'] = $isCollectMandate ? $data['collect_mandate_code'] : '';
                $contactUpdateArray['collect_mandate_signature_date'] = $isCollectMandate ? Carbon::make($data['collect_mandate_signature_date']): null;
                $contactUpdateArray['collect_mandate_first_run_date'] = $isCollectMandate ? Carbon::make($data['collect_mandate_first_run_date']): null;
                $contactUpdateArray['collect_mandate_collection_schema'] = $isCollectMandate ? 'core' : '';
            }

            $iban = $this->checkIban($data['iban'], 'persoon.');
            if($iban != ''){
                $contactUpdateArray['iban'] = $iban;
            }
            if($data['iban_attn'] != '') {
                $contactUpdateArray['iban_attn'] = $data['iban_attn'];
            }

            if(count($contactUpdateArray) > 0){
                $this->log(count($contactUpdateArray). ' contact velden bijgewerkt: ' . implode(', ', array_keys($contactUpdateArray)));
                $contactUpdateArray['updated_with'] = 'webform';
                $contact->update($contactUpdateArray);
            }

            $contact->organisation->update([
                'name' => $data['organisation_name'],
                'website' => $data['website'],
                'chamber_of_commerce_number' => $data['chamber_of_commerce_number'],
                'vat_number' => $data['vat_number'],
            ]);
            $this->log('Organisatie met id ' . $contact->organisation->id . ' bijgewerkt.');

            // Overige gegevens aan organisation hangen
            $this->addEmailToContact($data, $contact);
            $this->addPhoneNumberToContact($data, $contact);
            $this->addContactNotesToContact($data, $contact);
            $this->addContactToGroup($data, $contact, $ownerAndResponsibleUser);
            if (!$this->isVve) {
                $this->addContactToOccupations($data, $contact, $ownerAndResponsibleUser);
            }

            // Bij UPC bestaande contactpersoon aan opgegeven contactgroep(en) koppelen.
            if ($this->contactActie === 'UPC') {
                $this->addExistingContactpersonToGroup($data, $contact, $ownerAndResponsibleUser);
            }

            //freeFieldsFieldRecords updaten
            $tableId = FreeFieldsTable::where('table', 'contacts')->first()->id;
            $this->setFreeFieldsFieldRecords($contact, $dataFreeFieldContacts, $tableId);

            return $contact;
        }

        // Hoofdcontact is een persoon (ook bij een VvE-aanmelding).
        $this->log('Hoofdcontact is een persoon; persoon bijwerken.');
        $contactUpdateArray = [];

        if($data['did_agree_avg']){
            $contactUpdateArray['did_agree_avg'] = (bool)$data['did_agree_avg'];
        }
        if($data['date_did_agree_avg']){
            $contactUpdateArray['date_did_agree_avg'] = Carbon::make($data['date_did_agree_avg']);
        }
        if($data['is_collect_mandate']){
            $contactUpdateArray['is_collect_mandate'] = $isCollectMandate;
            $contactUpdateArray['collect_mandate_code'] = $isCollectMandate ? $data['collect_mandate_code'] : '';
            $contactUpdateArray['collect_mandate_signature_date'] = $isCollectMandate ? Carbon::make($data['collect_mandate_signature_date']): null;
            $contactUpdateArray['collect_mandate_first_run_date'] = $isCollectMandate ? Carbon::make($data['collect_mandate_first_run_date']): null;
            $contactUpdateArray['collect_mandate_collection_schema'] = $isCollectMandate ? 'core' : '';
        }

        $iban = $this->checkIban($data['iban'], 'persoon.');
        if($iban != ''){
            $contactUpdateArray['iban'] = $iban;
        }
        if($data['iban_attn'] != '') {
            $contactUpdateArray['iban_attn'] = $data['iban_attn'];
        }

        if(count($contactUpdateArray) > 0){
            $this->log(count($contactUpdateArray). ' contact velden bijgewerkt: ' . implode(', ', array_keys($contactUpdateArray)));
            $contactUpdateArray['updated_with'] = 'webform';
            $contact->update($contactUpdateArray);
        }

        $contactPersonUpdateArray = [];

        if($data['title_id']){
            $contactPersonUpdateArray['title_id'] = $titleValidator($data['title_id']);
        }

        // alleen achternaam check, dan laten voorletters, voornaam en tussenvoegsel ongemoeid
        if($this->onlyCheckLastName){
            $contactPersonUpdateArray['last_name'] = $data['last_name'];

        } else {
            if($data['initials']){
                $contactPersonUpdateArray['initials'] = $data['initials'];
            }

            if($data['first_name'] || $data['last_name'] || $data['last_name_prefix']){
                $contactPersonUpdateArray['first_name'] = $data['first_name'];
                $contactPersonUpdateArray['last_name_prefix'] = $data['last_name_prefix'];
                $contactPersonUpdateArray['last_name'] = $data['last_name'];
            }
        }

        if($data['date_of_birth']){
            $contactPersonUpdateArray['date_of_birth'] = $data['date_of_birth'];
        }

        if(count($contactPersonUpdateArray) > 0){
            $this->log(count($contactPersonUpdateArray). ' persoon velden bijgewerkt: ' . implode(', ', array_keys($contactPersonUpdateArray)));
            $contact->person->update($contactPersonUpdateArray);
        }

        // contact opnieuw ophalen tbv contactwijzigingen via PersonObserver
        $contact = Contact::find($contact->id);

        // Overige gegevens aan persoon hangen
        $this->addEmailToContact($data, $contact);
        $this->addPhoneNumberToContact($data, $contact);
        $this->addContactNotesToContact($data, $contact);
        $this->addContactToGroup($data, $contact, $ownerAndResponsibleUser);
        if (!$this->isVve) {
            $this->addContactToOccupations($data, $contact, $ownerAndResponsibleUser);
        }

        // Indien contact bijlage url meegegeven deze als document opslaan
        if($data['contact_attachment']){
            $this->addAttachment(
                description: 'Contact bijlage',
                documentCreatedFromCodeRef: 'contact',
                contactId: $contact->id,
                opportunityId: null,
                intakeId: null,
                campaignId: null,
                quotationRequestId: null,
                attachmentUrl: $data['contact_attachment']
            );
        }
        if($data['contact_attachment_2']){
            $this->addAttachment(
                description: 'Contact bijlage',
                documentCreatedFromCodeRef: 'contact',
                contactId: $contact->id,
                opportunityId: null,
                intakeId: null,
                campaignId: null,
                quotationRequestId: null,
                attachmentUrl: $data['contact_attachment_2']
            );
        }
        if($data['contact_attachment_3']){
            $this->addAttachment(
                description: 'Contact bijlage',
                documentCreatedFromCodeRef: 'contact',
                contactId: $contact->id,
                opportunityId: null,
                intakeId: null,
                campaignId: null,
                quotationRequestId: null,
                attachmentUrl: $data['contact_attachment_3']
            );
        }

        //freeFieldsFieldRecords updaten
        $tableId = FreeFieldsTable::where('table', 'contacts')->first()->id;
        $this->setFreeFieldsFieldRecords($contact, $dataFreeFieldContacts, $tableId);

        return $contact;
    }

    protected function setFreeFieldsFieldRecords($parent, ?array $data, $tableId): void
    {
//     Voor als je wilt debuggen:
//        $this->log('data:');
//        $this->log(json_encode($data));
        // Helemaal geen freefields voor webformulieren in gebruik, dan doen we niets
        if($data == null) {
            $this->log("Geen vrij velden gebruik voor webformulier in applicatie.");
            return;
        }

//    todo WM: opschonen
//        Wellicht niet nodig om alles te loggen hieronder wat ie doet ?!

        // doorlopen van alle vrije velden die gebruikt worden voor webformulieren (afh. van tableId (contacts of addresses)
        foreach(FreeFieldsField::whereNotNull('field_name_webform')->where('table_id', $tableId)->get() as $freeFieldsField) {
            $this->log("Vrij velden aanmaken/bijwerken voor tableId: " . $tableId . " en fieldId: " . $freeFieldsField->id . " (" .$freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform. ")");

            // Ophalen evt. van bestaand record (in parent staat of contact of adres gegevens waar deze vrije velden bijhoren)
            $freeFieldsFieldRecord = FreeFieldsFieldRecord::where('table_record_id', $parent->id)->where('field_id', $freeFieldsField->id)->whereHas('freeFieldsField', function ($query) use ($tableId) {
                $query->where('table_id', $tableId);
            })->first();

            $notSendOrEmpty = false;

            //when the freefield is not in the webform
            if(!isset($data[$freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform])) {
                $this->log('--- ' . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform . ' niet meegestuurd');
                $notSendOrEmpty = true;
            } else {
                //when the freefield is in the webform
                $this->log('--- ' . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform . ' meegestuurd');
                //if the webform field is not filled
                if($data[$freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform] == "") {
                    $this->log('--- ' . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform . ' leeg meegestuurd');
                    $notSendOrEmpty = true;
                }
            }

            $mandatoryAndNotExists = false;

            //if mandatory
            if ($freeFieldsField->mandatory) {
                //if record not exists in the database
                if (!$freeFieldsFieldRecord) {
                    $this->log('--- ' . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform . ' verplicht en nog niet bekend in de database');
                    $mandatoryAndNotExists = true;
                } else {
                    //if record exists in the database
                    $this->log('--- ' . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform . ' verplicht en al bekend in de database');
                }
            }

            // (niet meegestuurd of leeg) en Niet (verplicht en nog niet in database)
            if($notSendOrEmpty == true && $mandatoryAndNotExists == false){
                $this->log("Vrij velden niet meegestuurd en bestaat reeds of is niet verplicht.");

                // Skip naar volgend record
                continue;
            }

            // Indien record nog niet bestaat maak nieuw record aan.
            if(!$freeFieldsFieldRecord) {
                $this->log("Nieuw vrije veld aanmaken voor parent id: " . $parent->id);
                $freeFieldsFieldRecord = new FreeFieldsFieldRecord();
                $freeFieldsFieldRecord->table_record_id = $parent->id;
                $freeFieldsFieldRecord->field_id = $freeFieldsField->id;
            } else {
                // Indien record wel bestaat dan alleen bijwerken
                $this->log("Bestaande vrije veld wijzen voor parent id: " . $parent->id);
            }

            $this->log("Mapping veld: " . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform);
            $fieldValue = $data[$freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform];
            $this->log("Waarde: " . $fieldValue);

            // als veld verplicht, maar waarde is leeg dan vullen met default waarde (alleen bij nieuwe)
            if($freeFieldsField->mandatory === 1 && $fieldValue == "") {
                $fieldValue = $freeFieldsField->default_value;
            }

            // als waarde niet leeg, check opgegeven in juiste format type verwerk veld in juiste format veld.
            if($fieldValue != "") {

                switch ($freeFieldsField->freeFieldsFieldFormat->format_type) {
                    case 'boolean':
                        if($fieldValue != 1 && $fieldValue != 0) {
                            $this->error("Opgegeven waarde moet een 1 of een 0 zijn");
                            $fieldValue = "";
                        }
                        // Check max lengte
                        if ($freeFieldsField->freeFieldsFieldFormat->format_length != null && $freeFieldsField->freeFieldsFieldFormat->format_length > 0 && (strlen($fieldValue) > $freeFieldsField->freeFieldsFieldFormat->format_length)) {
                            $this->error("Opgegeven waarde is te lang, maximaal " . $freeFieldsField->freeFieldsFieldFormat->format_length . " karakter(s)  toegestaan");
                        }
                        $freeFieldsFieldRecord->field_value_boolean = $fieldValue;
                        break;
                    case 'text_short':
                    case 'text_long':
                        // Check max lengte
                        if ($freeFieldsField->freeFieldsFieldFormat->format_length != null && $freeFieldsField->freeFieldsFieldFormat->format_length > 0 && (strlen($fieldValue) > $freeFieldsField->freeFieldsFieldFormat->format_length)) {
                            $this->error("Opgegeven waarde is te lang, maximaal " . $freeFieldsField->freeFieldsFieldFormat->format_length . " karakter(s)  toegestaan");
                        }
                        $freeFieldsFieldRecord->field_value_text = $fieldValue;
                        break;
                    case 'int':
                        if(!is_numeric($fieldValue)) {
                            $this->error("Opgegeven waarde moet een cijfer zijn");
                            $fieldValue = "";
                        }
                        // Check max lengte
                        if ($freeFieldsField->freeFieldsFieldFormat->format_length != null && $freeFieldsField->freeFieldsFieldFormat->format_length > 0 && (strlen($fieldValue) > $freeFieldsField->freeFieldsFieldFormat->format_length)) {
                            $this->error("Opgegeven waarde is te lang, maximaal " . $freeFieldsField->freeFieldsFieldFormat->format_length . " karakter(s)  toegestaan");
                        }
                        $freeFieldsFieldRecord->field_value_int = $fieldValue;
                        break;
                    case 'double_2_dec':
                    case 'amount_euro':
//                        $formattedField = str_replace(',', '.', $fieldValue);
                        $formattedField = $this->sanitizeDecimals($fieldValue);
                        $formattedFieldArray = explode(".", $formattedField);

                        if(!is_numeric($formattedField)) {
                            $this->error("Opgegeven waarde moet een cijfer zijn.");
                            $formattedField = "";
                        }

                        // Check max lengte voor de decimaal verdeler (is format_lengte - 1 - format_decimals)
                        $maxLengteBeforeDecimalSeparator = $freeFieldsField->freeFieldsFieldFormat->format_length - 1 - $freeFieldsField->freeFieldsFieldFormat->format_decimals;
                        if ($freeFieldsField->freeFieldsFieldFormat->format_length != null && $freeFieldsField->freeFieldsFieldFormat->format_length > 0
                            && strlen($formattedFieldArray[0]) > $maxLengteBeforeDecimalSeparator ) {
                            $this->error("Opgegeven waarde is te lang, maximaal " . $maxLengteBeforeDecimalSeparator . " cijfers voor decimaal verdeler  toegestaan");
                        }
                        // Check max lengte na de decimaal verdeler (format_decimals)
                        if ((isset($formattedFieldArray[1]) && strlen($formattedFieldArray[1]) > $freeFieldsField->freeFieldsFieldFormat->format_decimals)) {
                            $this->error("Opgegeven waarde is te lang, maximaal " . $freeFieldsField->freeFieldsFieldFormat->format_decimals . " decimalen  toegestaan");
                        }

                        $freeFieldsFieldRecord->field_value_double = $formattedField;

                        break;
                    case 'date':
                        try {
                            $dateTime = Carbon::createFromFormat('Y-m-d', $fieldValue);
                            $freeFieldsFieldRecord->field_value_datetime = $dateTime->toDateTime();
                        } catch (\InvalidArgumentException $e) {
                            $this->error("Opgegeven waarde moet een datum zijn van het formaat: Y-m-d");
                            $freeFieldsFieldRecord->field_value_datetime = "";
                        }
                        break;
                    case 'datetime':
                        try {
                            $dateTime = Carbon::createFromFormat('Y-m-d H:i', $fieldValue);
                            $freeFieldsFieldRecord->field_value_datetime = $dateTime->toDateTime();
                        } catch (\InvalidArgumentException $e) {
                            $this->error("Opgegeven waarde moet een datum en tijd zijn van het formaat: Y-m-d H:i ");
                            $freeFieldsFieldRecord->field_value_datetime = "";

                        }
                        break;
                }

            }

            // indien er een masker van toepassing is, check dit masker
            if($freeFieldsField->mask != '') {
                $this->log("free field heeft een mask: " . $freeFieldsField->mask);
                if($this->checkMask($data[$freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform], $freeFieldsField->mask)) {
                    $this->log("Mask check ok, opslaan freeFieldsFieldRecord");
                    $freeFieldsFieldRecord->save();
                } else {
                    $this->error('De waarde \'' . $data[$freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform] . '\' voor ' . $freeFieldsField->freeFieldsTable->prefix_field_name_webform . $freeFieldsField->field_name_webform . ' voldoet niet aan het masker \'' . $freeFieldsField->mask . '\' voor dit veld');
                }
            } else {
                $this->log("Geen Mask, opslaan freeFieldsFieldRecord");
                $freeFieldsFieldRecord->save();
            }
        }
    }

    protected function checkMask($value, $mask)
    {
        //explode the mask
        $explodedMask = str_split($mask);
        $explodedValue = str_split($value);

        //if mask contains no ? and value and mask are not the same length we can skip all this and return false
        if (!strpos($mask, '?') && count($explodedMask) != count($explodedValue)) {
            return false;
        }

        // check of masker klopt voor meegegeven waarde
        foreach($explodedMask as $key => $char) {
            switch ($char) {
                case '9':
                    if (!preg_match('/^[0-9]$/', $explodedValue[$key])) {
                        return false;
                    }
                    break;
                case 'a':
                    if (!preg_match('/^[a-zA-Z]$/', $explodedValue[$key])) {
                        return false;
                    }
                    break;
                case 'x':
                    if (!preg_match('/^[a-zA-Z0-9]$/', $explodedValue[$key])) {
                        return false;
                    }
                    break;
                default:
                    if ($explodedValue[$key] != $char) {
                        return false;
                    }
                    break;
            }
        }

        return true;
    }

    protected function addDongleToAddress(Address $address, $data, Webform $webform)
    {
        if ($data['dongle_type_read_out_id'] != '') {
            $this->log('Er zijn dongel gegevens meegegeven');

            $addressDongleTypeReadOut = AddressDongleTypeReadOut::find($data['dongle_type_read_out_id']);
            if (!$addressDongleTypeReadOut) {
                $this->error('Ongeldige waarde voor type dongel meegegeven.');
            }

            $hasTypeDongle = AddressDongleTypeDongle::where('type_read_out_id', $data['dongle_type_read_out_id'])->exists();
            // todo WM: check of we hier ook nog een isset check moeten doen?
            if($hasTypeDongle && $data['dongle_type_dongle_id']){
                $addressDongleTypeDongle = AddressDongleTypeDongle::where('id', $data['dongle_type_dongle_id'])->where('type_read_out_id', $data['dongle_type_read_out_id'])->first();
                if (!$addressDongleTypeDongle) {
                    $this->error('Ongeldige waarde voor type dongel meegegeven.');
                }
            } else {
                $data['dongle_type_dongle_id'] = '';
            }

            if($data['dongle_energy_id'] && !is_numeric($data['dongle_energy_id'])) {
                $this->error('Ongeldige waarde voor energie id meegegeven. Moet numeric zijn');
            }

            // Voor aanmaak van Dongel worden created by and updated by via observers altijd bepaald obv Auth::id
            // Die moeten we eerst even setten als we dus hier vanuit webform komen.
            $responsibleUser = User::find($webform->responsible_user_id);
            if($responsibleUser){
                Auth::setUser($responsibleUser);
                $this->log('Dongel verantwoordelijke gebruiker : ' . $webform->responsible_user_id);
            }else{
                $responsibleTeam = Team::find($webform->responsible_team_id);
                if($responsibleTeam && $responsibleTeam->users ){
                    $teamFirstUser = $responsibleTeam->users->first();
                    Auth::setUser($teamFirstUser);
                    $this->log('Dongel verantwoordelijke gebruiker : ' . $teamFirstUser->id);
                }else{
                    $this->log('Dongel verantwoordelijke gebruiker : onbekend');
                }
            }

            $addressDongleData = [
                'address_id' => $address->id,
                'type_read_out_id' => $data['dongle_type_read_out_id'],
                'mac_number' => $data['dongle_mac_number']?: null,
                'type_dongle_id' => $data['dongle_type_dongle_id']?: null,
                'energy_id' => $data['dongle_energy_id']?: null,
                'date_signed' => $data['dongle_date_signed']?: null,
                'date_start' => $data['dongle_date_start']?: null,
                'date_end' => $data['dongle_date_end']?: null,
            ];
            $addressDongle = new AddressDongle();
            $addressDongle->fill($addressDongleData);
            $addressDongle->save();

            $this->log('Koppeling met dongel gemaakt.');

        } else {
            $this->log('Er zijn geen dongel gegevens meegegeven.');
        }

    }

    protected function addEnergySupplierToAddress(Address $address, $data)
    {
        if ($data['energy_supplier_id'] != '') {
            $this->log('Er is een energie leverancier meegegeven');

            $energySupplier = EnergySupplier::find($data['energy_supplier_id']);
            if (!$energySupplier) {
                $this->error('Ongeldige waarde voor energie leverancier meegegeven.');
            }

            $energySupplierType = EnergySupplierType::find($data['energy_supply_type_id']);
            if (!$energySupplierType) {
                $this->error('Ongeldige waarde voor energie leverancier type meegegeven.');
            }

            $energySupplierStatusId = null;
            if ($data['energy_supplier_id'] != '' && $data['energy_supply_status_id'] != '') {
                $energySupplierStatus = EnergySupplierStatus::find($data['energy_supply_status_id']);
                if (!$energySupplierStatus) {
                    $this->log('Ongeldige waarde voor energie leverancier status meegegeven. Default naar null');
                } else {
                    $energySupplierStatusId = $energySupplierStatus->id;
                }
            }

            if (AddressEnergySupplier::where('address_id', $address->id)->where('energy_supplier_id', $energySupplier->id)->exists()) {
                $this->log('Koppeling met energieleverancier ' . $energySupplier->name . ' bestaat al; niet opnieuw aangemaakt.');
                return;
            }

            $addressEnergySupplierData = [
                'address_id' => $address->id,
                'energy_supplier_id' => $energySupplier->id,
                'es_number' => $data['es_number'],
                'energy_supply_type_id' => $energySupplierType->id,
                'member_since' => $data['member_since'] ?: '2000-01-01',
                'energy_supply_status_id' => $energySupplierStatusId,
            ];

            $addressEnergySupplier = new AddressEnergySupplier();
            $addressEnergySupplier->fill($addressEnergySupplierData);

            $this->syncPreviousAddressEnergySupplierEndDate($addressEnergySupplier);

            $addressEnergySupplierController = new AddressEnergySupplierController();
            $response = $addressEnergySupplierController->validateAddressEnergySupplier($addressEnergySupplier, false);

            if($response){
                $this->log('Koppeling met energieleverancier ' . $energySupplier->name . ' NIET gemaakt.');
                $this->log($response);
            } else {
                $addressEnergySupplier->save();
                $this->log('Koppeling met energieleverancier ' . $energySupplier->name . ' gemaakt.');

                $participations = $address->participations;
                foreach ($participations as $participation) {
                    $projectType = $participation->project->projectType;
                    if ($projectType->code_ref === 'postalcode_link_capital') {
                        $revenuesKwhHelper = new RevenuesKwhHelper();

                        $revenuesKwhHelper->checkAndSplitRevenuePartsKwh(
                            $participation,
                            $addressEnergySupplier->member_since,
                            $addressEnergySupplier
                        );

                        $revenuesKwhHelper->refreshDistributionPartsKwhEnergySupplierDataForParticipation($participation);
                    }
                }
            }
        } else {
            $this->log('Er is geen energie leverancier meegegeven, niet koppelen.');
        }
    }

    protected function getPreviousRelevantAddressEnergySupplier(AddressEnergySupplier $addressEnergySupplier): ?AddressEnergySupplier
    {
        if (!$addressEnergySupplier->member_since) {
            return null;
        }

        return AddressEnergySupplier::query()
            ->where('address_id', $addressEnergySupplier->address_id)
            ->where('id', '!=', $addressEnergySupplier->id)
            ->whereIn('energy_supply_type_id', [2, 3])
            ->whereNotNull('member_since')
            ->where('member_since', '<', $addressEnergySupplier->member_since)
            ->orderBy('member_since', 'desc')
            ->orderBy('id', 'desc')
            ->first();
    }

    protected function syncPreviousAddressEnergySupplierEndDate(AddressEnergySupplier $addressEnergySupplier): void
    {
        if (!$addressEnergySupplier->member_since) {
            return;
        }

        $previousAddressEnergySupplier = $this->getPreviousRelevantAddressEnergySupplier($addressEnergySupplier);

        if (!$previousAddressEnergySupplier) {
            return;
        }

        $newEndDate = Carbon::parse($addressEnergySupplier->member_since)->subDay()->format('Y-m-d');

        $previousAddressEnergySupplier->end_date = $newEndDate;
        $previousAddressEnergySupplier->save();
    }

    protected function addEnergyConsumptionGasToAddress(Address $address, $data)
    {
        if ($data['date_begin'] != '' || $data['date_end'] != '') {
            $this->log('Er is een verbruiksperiode meegegeven');

            $addressEnergyConsumptionGas = AddressEnergyConsumptionGas::where('address_id', $address->id)->where('date_begin',  Carbon::parse($data['date_begin'])->format('Y-m-d'))->where('date_end',  Carbon::parse($data['date_end'])->format('Y-m-d'));
            if ($addressEnergyConsumptionGas->exists()) {
                $this->log('Verbruik gas gevonden voor periode ' . Carbon::parse($data['date_begin'])->format('d-m-Y') . ' t/m ' . Carbon::parse($data['date_end'])->format('d-m-Y') . ', deze worden bijgewerkt.');
                //update
                $addressEnergyConsumptionGas->update([
                    'consumption' => $data['consumption'] ?: 0,
                    'proposed_variable_rate' => $data['proposed_variable_rate'] ?: 0,
                    'proposed_fixed_rate' => $data['proposed_fixed_rate'] ?: 0,
                    'total_variable_costs' => $data['total_variable_costs'] ?: 0,
                    'total_fixed_costs' => $data['total_fixed_costs'] ?: 0,
                ]);
            } else {
                $addressEnergyConsumptionGasCheck = AddressEnergyConsumptionGas::where('address_id', $address->id)
                    ->where(function ($query) use ($data) {
                        $query->whereBetween('date_begin', [$data['date_begin'], $data['date_end']])
                            ->orWhereBetween('date_end', [$data['date_begin'], $data['date_end']]);
                    });

                if ($addressEnergyConsumptionGasCheck->exists()) {
                    $this->log('Verbruik gas voor periode ' . Carbon::parse($data['date_begin'])->format('d-m-Y') . ' t/m ' . Carbon::parse($data['date_end'])->format('d-m-Y') . ' overlapt met een andere verbruikperiode, deze gegevens worden NIET verwerkt.');
                }else{
                    //create new
                    AddressEnergyConsumptionGas::create([
                        'address_id' => $address->id,
                        'date_begin' => Carbon::parse($data['date_begin'])->format('Y-m-d'),
                        'date_end' => Carbon::parse($data['date_end'])->format('Y-m-d'),
                        'consumption' => $data['consumption'] ?: 0,
                        'proposed_variable_rate' => $data['proposed_variable_rate'] ?: 0,
                        'proposed_fixed_rate' => $data['proposed_fixed_rate'] ?: 0,
                        'total_variable_costs' => $data['total_variable_costs'] ?: 0,
                        'total_fixed_costs' => $data['total_fixed_costs'] ?: 0,
                    ]);

                }

            }

        } else {
            $this->log('Er is geen verbruiksperiode meegegeven, kan geen gas verbruik vastleggen');
        }
    }

    protected function addEnergyConsumptionElectricityToAddress(Address $address, $data)
    {
        if ($data['date_begin'] != '' || $data['date_end'] != '') {
            $this->log('Er is een verbruiksperiode meegegeven');

            $addressEnergyConsumptionElectricity = AddressEnergyConsumptionElectricity::where('address_id', $address->id)->where('date_begin',  Carbon::parse($data['date_begin'])->format('Y-m-d'))->where('date_end',  Carbon::parse($data['date_end'])->format('Y-m-d'));
            if ($addressEnergyConsumptionElectricity->exists()) {
                $this->log('Verbruik elektriciteit gevonden voor periode ' . Carbon::parse($data['date_begin'])->format('d-m-Y') . ' t/m ' . Carbon::parse($data['date_end'])->format('d-m-Y') . ', deze worden bijgewerkt.');
                //update
                $addressEnergyConsumptionElectricity->update([
                    'consumption_high' => $data['consumption_high'] ?: 0,
                    'consumption_low' => $data['consumption_low'] ?: 0,
                    'return_high' => $data['return_high'] ?: 0,
                    'return_low' => $data['return_low'] ?: 0,
                    'proposed_variable_rate_high' => $data['proposed_variable_rate_high'] ?: 0,
                    'proposed_variable_rate_low' => $data['proposed_variable_rate_low'] ?: 0,
                    'proposed_fixed_rate_high' => $data['proposed_fixed_rate_high'] ?: 0,
                    'proposed_fixed_rate_low' => $data['proposed_fixed_rate_low'] ?: 0,
                    'total_variable_costs_high' => $data['total_variable_costs_high'] ?: 0,
                    'total_variable_costs_low' => $data['total_variable_costs_low'] ?: 0,
                    'total_fixed_costs_high' => $data['total_fixed_costs_high'] ?: 0,
                    'total_fixed_costs_low' => $data['total_fixed_costs_low'] ?: 0,
                ]);
            } else {
                $addressEnergyConsumptionElectricityCheck = AddressEnergyConsumptionElectricity::where('address_id', $address->id)
                    ->where(function ($query) use ($data) {
                        $query->whereBetween('date_begin', [$data['date_begin'], $data['date_end']])
                            ->orWhereBetween('date_end', [$data['date_begin'], $data['date_end']]);
                    });

                if ($addressEnergyConsumptionElectricityCheck->exists()) {
                    $this->log('Verbruik elektriciteit voor periode ' . Carbon::parse($data['date_begin'])->format('d-m-Y') . ' t/m ' . Carbon::parse($data['date_end'])->format('d-m-Y') . ' overlapt met een andere verbruikperiode, deze gegevens worden NIET verwerkt.');
                }else{
                    //create new
                    AddressEnergyConsumptionElectricity::create([
                        'address_id' => $address->id,
                        'date_begin' => Carbon::parse($data['date_begin'])->format('Y-m-d'),
                        'date_end' => Carbon::parse($data['date_end'])->format('Y-m-d'),
                        'consumption_high' => $data['consumption_high'] ?: 0,
                        'consumption_low' => $data['consumption_low'] ?: 0,
                        'return_high' => $data['return_high'] ?: 0,
                        'return_low' => $data['return_low'] ?: 0,
                        'proposed_variable_rate_high' => $data['proposed_variable_rate_high'] ?: 0,
                        'proposed_variable_rate_low' => $data['proposed_variable_rate_low'] ?: 0,
                        'proposed_fixed_rate_high' => $data['proposed_fixed_rate_high'] ?: 0,
                        'proposed_fixed_rate_low' => $data['proposed_fixed_rate_low'] ?: 0,
                        'total_variable_costs_high' => $data['total_variable_costs_high'] ?: 0,
                        'total_variable_costs_low' => $data['total_variable_costs_low'] ?: 0,
                        'total_fixed_costs_high' => $data['total_fixed_costs_high'] ?: 0,
                        'total_fixed_costs_low' => $data['total_fixed_costs_low'] ?: 0,
                    ]);

                }

            }

        } else {
            $this->log('Er is geen verbruiksperiode meegegeven, kan geen elektriciteit verbruik vastleggen');
        }
    }

    protected function addIntakeToAddress(Address $address, array $dataIntake, array $dataOpportunity, array $dataQuotationRequest, Webform $webform)
    {
        if (!$dataIntake['intake_id'] && $dataIntake['campaign_id']) {

            // Voor aanmaak van Intake, Opportunity en/of QuotationRequest worden created by and updated by via observers altijd bepaald obv Auth::id
            // Die moeten we eerst even setten als we dus hier vanuit webform komen.
            $responsibleUser = User::find($webform->responsible_user_id);
            if($responsibleUser){
                Auth::setUser($responsibleUser);
                $this->log('Intake verantwoordelijke gebruiker : ' . $webform->responsible_user_id);
            }else{
                $responsibleTeam = Team::find($webform->responsible_team_id);
                if($responsibleTeam && $responsibleTeam->users ){
                    $teamFirstUser = $responsibleTeam->users->first();
                    Auth::setUser($teamFirstUser);
                    $this->log('Intake verantwoordelijke gebruiker : ' . $teamFirstUser->id);
                }else{
                    $this->log('Intake verantwoordelijke gebruiker : onbekend');
                }
            }

            $this->log('Er is een campagne meegegeven, intake aanmaken.');
            $campaign = Campaign::find($dataIntake['campaign_id']);
            if (!$campaign) $this->error('Er is een ongeldige waarde voor campagne meegegeven.');

            $intakeStatus = IntakeStatus::find($dataIntake['status_id']);
            if (!$intakeStatus) {
                $this->log('Er is geen bekende waarde voor intake status meegegeven, default naar "open"');
                $intakeStatus = IntakeStatus::find(1);
            }

            $reasons = IntakeReason::whereIn('id', explode(',', $dataIntake['reason_ids']))->get();
            $sources = IntakeSource::whereIn('id', explode(',', $dataIntake['source_ids']))->get();
            $intakeMeasures = Measure::whereIn('id', explode(',', $dataIntake['measure_ids']))->get();
            $measure = Measure::find($dataIntake['measure_id']);
            if ($intakeMeasures && count($intakeMeasures)>0 ){
                $measureCategories = MeasureCategory::whereIn('id', array_unique($intakeMeasures->pluck('measure_category_id')->toArray() ) )->get();
            } elseif ($measure) {
                $measureCategories = MeasureCategory::where('id', $measure->measure_category_id)->get();
            } else {
                $measureCategories = MeasureCategory::whereIn('id', explode(',', $dataIntake['measure_categorie_ids']))->get();
            }

            $createNewIntake = true;
            if ($dataIntake['external_code']) {
                $intake = Intake::where('external_code', $dataIntake['external_code'])->first();
                if (!$intake && isset($dataIntake['external_code'])) {
                    $this->log('Meegegeven intake_id_extern (' . $dataIntake['external_code'] . ') nog niet bekend. Nieuwe intake aanmaken.');
                } else {
                    $this->log("Intake met id " . $intake->id . " gevonden bij intake_id_extern (" . $dataIntake['external_code'] . "). Geen nieuwe intake aanmaken");
                    $createNewIntake = false;
                }
            } else {
                $this->log("Geen external_code meegegeven");
            }
            if ($createNewIntake) {
                $intake = Intake::create([
                    'external_code' => !empty($dataIntake['external_code']) ? $dataIntake['external_code'] : null,
                    'contact_id' => $address->contact->id,
                    'address_id' => $address->id,
                    'intake_status_id' => $intakeStatus->id,
                    'campaign_id' => $campaign->id,
                    'note' => $dataIntake['note'],
                ]);
                $this->log("Intake met id " . $intake->id . " aangemaakt en gekoppeld aan adres id " . $address->id . ".");
            }

            $intake->reasons()->sync($reasons->pluck('id'));
            $this->log("Intake gekoppeld aan motivaties: " . $reasons->implode('name', ', '));

            $intake->sources()->sync($sources->pluck('id'));
            $this->log("Intake gekoppeld aan aanmeldingsbronnen: " . $sources->implode('name', ', '));

            $intake->measuresRequested()->sync($measureCategories->pluck('id'));
            $this->log("Intake gekoppeld aan interesses: " . $measureCategories->implode('name', ', '));

            $statusIdClosedWithOpportunity = IntakeStatus::where('code_ref', 'closed_with_opportunity')->first()->id;
            // Intake maatregelen meegegeven, aanmaken kansen (per intake maatregel)
            $firstOpportunity = true;
            $saveOpportunity = null;
            foreach ($intakeMeasures as $intakeMeasure) {
                $this->log("Intake maatregelen meegegeven. Kans voor intake maatregel specifiek '" . $intakeMeasure->name . "' aanmaken (status Actief)");
                $opportunity = $this->addOpportunity($intakeMeasure, $intake, $dataOpportunity, $dataQuotationRequest, $webform);
                if($firstOpportunity){
                    $saveOpportunity = clone $opportunity;
                    $firstOpportunity = false;
                }
            }
            // precies 1 intake maatregel, dan aangemaakte kans straks koppelen aan taak.
            if(count($intakeMeasures) == 1 && $opportunity != null){
                $this->opportunityForTask = $opportunity;
            }

            // indien intake status 'Afgesloten met kans' en er is specifieke maatregel meegegeven, dan ook meteen kans aanmaken.
            if($measure && $intakeStatus->id == $statusIdClosedWithOpportunity){
                $this->log("Intake status 'Afgesloten met kans' meegegeven. Kans voor maatregel specifiek '" . $measure->name . "' aanmaken (status Actief)");
                $opportunity = $this->addOpportunity($measure, $intake, $dataOpportunity, $dataQuotationRequest, $webform);
                if($firstOpportunity){
                    $saveOpportunity = clone $opportunity;
                }
                // deze aangemaakte kans straks koppelen aan taak (overschrijft dus evt. de "los" meegegeven intake maatregel.
                if($opportunity != null){
                    $this->opportunityForTask = $opportunity;
                }
            }

            // Indien geen intake maatregelen zijn mee gegeven (niet via intake_maatregel_ids en niet via intake_maatregel_id),
            // dan nog wel interesses doorlopen voor check of er een workflow intake maatregel van toepassing is.
            if((!$intakeMeasures || count($intakeMeasures) == 0) && !$measure) {
                $this->log("Intake interesses meegegeven. Check op workflow intake per interesse");
                // check workflow maak kans voor interesses (maatregel categorieen). indien aan, maak kans (en vandaar uit wellicht ook nog offerteverzoek)
                foreach ($measureCategories as $measureCategory) {
                    if ($measureCategory->uses_wf_create_opportunity) {
                        $this->createOpportunityToEmail [] = $measureCategory->id;
                        $this->processWorkflowCreateOpportunity = true;
                    }
                }
            }

            // Indien kans bijlage url meegegeven deze als document opslaan
            if($dataIntake['intake_opportunity_attachment']){
                $documentCreatedFromCodeRef = $saveOpportunity ? 'opportunity' : 'intake';
                $this->addAttachment(
                    description: 'Intake kans bijlage',
                    documentCreatedFromCodeRef: $documentCreatedFromCodeRef,
                    contactId: $intake->contact_id,
                    opportunityId: $saveOpportunity ? $saveOpportunity->id : null,
                    intakeId: $intake->id,
                    campaignId: null,
                    quotationRequestId: null,
                    attachmentUrl: $dataIntake['intake_opportunity_attachment']
                );
            }
            if($dataIntake['intake_opportunity_attachment_2']){
                $documentCreatedFromCodeRef = $saveOpportunity ? 'opportunity' : 'intake';
                $this->addAttachment(
                    description: 'Intake kans bijlage',
                    documentCreatedFromCodeRef: $documentCreatedFromCodeRef,
                    contactId: $intake->contact_id,
                    opportunityId: $saveOpportunity ? $saveOpportunity->id : null,
                    intakeId: $intake->id,
                    campaignId: null,
                    quotationRequestId: null,
                    attachmentUrl: $dataIntake['intake_opportunity_attachment_2']
                );
            }
            if($dataIntake['intake_opportunity_attachment_3']){
                $documentCreatedFromCodeRef = $saveOpportunity ? 'opportunity' : 'intake';
                $this->addAttachment(
                    description: 'Intake kans bijlage',
                    documentCreatedFromCodeRef: $documentCreatedFromCodeRef,
                    contactId: $intake->contact_id,
                    opportunityId: $saveOpportunity ? $saveOpportunity->id : null,
                    intakeId: $intake->id,
                    campaignId: null,
                    quotationRequestId: null,
                    attachmentUrl: $dataIntake['intake_opportunity_attachment_3']
                );
            }

            return $intake;
        } else {
            $this->log('Er is intake_id meegegeven of geen campagne meegegeven, intake niet nieuw aanmaken.');
        }
    }

    protected function addOpportunityToExistingIntake(array $dataIntake, array $dataOpportunity, array $dataQuotationRequest, Webform $webform)
    {
        if ($dataIntake['intake_id']) {

            $intake = Intake::find($dataIntake['intake_id']);
            if (!$intake) {
                $this->error('Er is een ongeldige waarde voor intake_id (' . (isset($dataIntake['intake_id']) ? $dataIntake['intake_id'] : "") . ') meegegeven.');
            } else {
                $this->log("Intake met id " . $intake->id . " gevonden.");
            }

            // Voor aanmaak van Intake, Opportunity en/of QuotationRequest worden created by and updated by via observers altijd bepaald obv Auth::id
            // Die moeten we eerst even setten als we dus hier vanuit webform komen.
            $responsibleUser = User::find($webform->responsible_user_id);
            if($responsibleUser){
                Auth::setUser($responsibleUser);
                $this->log('Kans verantwoordelijke gebruiker : ' . $webform->responsible_user_id);
            }else{
                $responsibleTeam = Team::find($webform->responsible_team_id);
                if($responsibleTeam && $responsibleTeam->users ){
                    $teamFirstUser = $responsibleTeam->users->first();
                    Auth::setUser($teamFirstUser);
                    $this->log('Kans verantwoordelijke gebruiker : ' . $teamFirstUser->id);
                }else{
                    $this->log('Kans verantwoordelijke gebruiker : onbekend');
                }
            }

            $intakeMeasures = Measure::whereIn('id', explode(',', $dataIntake['measure_ids']))->get();
            if ($intakeMeasures && count($intakeMeasures)>0 ){
                $measureCategories = MeasureCategory::whereIn('id', array_unique($intakeMeasures->pluck('measure_category_id')->toArray() ) )->get();
            }

            $intake->measuresRequested()->syncWithoutDetaching($measureCategories->pluck('id'));
            $this->log("Intake gekoppeld aan interesses: " . $measureCategories->implode('name', ', '));

            // Intake maatregelen meegegeven, aanmaken kansen (per intake maatregel)
            foreach ($intakeMeasures as $intakeMeasure) {
                $this->log("Intake maatregelen meegegeven. Kans voor intake maatregel specifiek '" . $intakeMeasure->name . "' aanmaken (status Actief)");
                $opportunity = $this->addOpportunity($intakeMeasure, $intake, $dataOpportunity, $dataQuotationRequest, $webform);
            }
        } else {
            $this->log('Er is geen intake_id meegegeven, kans(en) bij intake niet aanmaken.');
        }
    }
    protected function addQuotationRequestToExistingOpportunity(array $dataOpportunity, array $dataQuotationRequest, Webform $webform)
    {
        if ($dataOpportunity['opportunity_id']) {

            $opportunity = Opportunity::find($dataOpportunity['opportunity_id']);
            if (!$opportunity) {
                $this->error('Er is een ongeldige waarde voor kans_id (' . $dataOpportunity['opportunity_id'] . ') meegegeven.');
            } else {
                $this->log("Kans met id " . $opportunity->id . " gevonden.");
            }
            // Als kans_code is meegegeven, dan werken we die bij
            if ($dataOpportunity['opportunity_code']) {
                if($opportunity){
                    $opportunity->opportunity_code = $dataOpportunity['opportunity_code'];
                    $opportunity->save();
                    $this->log('Kans code ' . $dataOpportunity['opportunity_code'] . ' bijgewerkt bij kans ' . $opportunity->number . ' (' . $opportunity->id. ').');
                }
            }

            $this->addQuotationRequestToOpportunity($dataQuotationRequest, $opportunity, $webform);

        } else {
            $this->log('Er is geen kans_id meegegeven, kansactie bij kans niet aanmaken.');
        }
    }

    /**
     * @param $measure
     * @param $intake
     */
    protected function addOpportunity($measure, $intake, array $dataOpportunity, array $dataQuotationRequest, Webform $webform)
    {
        $statusOpportunity = OpportunityStatus::where('code_ref', 'active')->first()->id;
        // Als kans_code is meegegeven, dan werken we die bij
        $opportunityCode = null;
        if ($dataOpportunity['opportunity_code']) {
            $opportunityCode = $dataOpportunity['opportunity_code'];
        }

        $opportunity = null;
        if($statusOpportunity) {
            $opportunity = Opportunity::create([
                'opportunity_code' => $opportunityCode,
                'measure_category_id' => $measure->measureCategory->id,
                'status_id' => $statusOpportunity,
                'intake_id' => $intake->id,
                'quotation_text' => '',
                'desired_date' => null,
                'evaluation_agreed_date' => null,
            ]);
            $opportunity->measures()->sync($measure->id);
            $this->log("Kans met id " . $opportunity->id . " aangemaakt met maatregel categorie '" . $measure->measureCategory->name . "' en maatregel specifiek '" . $measure->name . "' en gekoppeld aan intake id " . $intake->id . ".");
            if($opportunityCode){
                $this->log('Kans code bij deze nieuwe kans ' . $opportunityCode . '.');
            }

            $this->addQuotationRequestToOpportunity($dataQuotationRequest, $opportunity, $webform);

        } else {
            $this->log('Er is geen kans status "Actief" gevonden, kans niet aangemaakt.');
        }
        return $opportunity;
    }

    protected function addHousingFileToAddress(Address $address, array $data, Webform $webform)
    {
        // Is er een housingfile veld meegegeven
        if(!isset($data['building_type_id'])
            && !isset($data['build_year'])
            && !isset($data['is_house_for_sale'])
            && !isset($data['is_monument'])
            && !isset($data['surface'])
            && !isset($data['roof_type_id'])
            && !isset($data['energy_label_id'])
            && !isset($data['floors'])
            && !isset($data['energy_label_status_id'])
            && !isset($data['number_of_residents'])
            && !isset($data['revenue_solar_panels'])
            && !isset($data['remark'])
            && !isset($data['remark_coach'])
            && !isset($data['amount_electricity'])
            && !isset($data['amount_gas'])
            && !isset($data['boiler_setting_comfort_heat'])
            && !isset($data['measure_campaign_id'])
            && !isset($data['measure_ids'])
            && !isset($data['measure_dates'])
            && !isset($data['measure_answers'])
            && !isset($data['measure_status_ids'])
            && !isset($data['measure_floors_ids'])
            && !isset($data['measure_sides_ids'])
            && !isset($data['measure_type_brands'])
        ){
            $this->log('Er zijn geen woondossiergegevens meegegeven.');
            return null;
        }

        // Voor aanmaak van Housing file wordt created by and updated by via HousingFileObserver altijd bepaald obv Auth::id
        // Die moeten we eerst even setten als we dus hier vanuit webform komen.
        $responsibleUser = User::find($webform->responsible_user_id);
        if($responsibleUser){
            Auth::setUser($responsibleUser);
            $this->log('Woondossier verantwoordelijke gebruiker : ' . $webform->responsible_user_id);
        }else{
            $responsibleTeam = Team::find($webform->responsible_team_id);
            if($responsibleTeam && $responsibleTeam->users ){
                $teamFirstUser = $responsibleTeam->users->first();
                Auth::setUser($teamFirstUser);
                $this->log('Woondossier verantwoordelijke gebruiker : ' . $teamFirstUser->id);
            }else{
                $this->log('Woondossier verantwoordelijke gebruiker : onbekend');
            }
        }

        // init values
        // check of housingfile al bestaat
        $housingFile = HousingFile::where('address_id', $address->id)
            ->where('origin_application', HousingFileApplication::ECONOBIS)
            ->orderBy('id', 'desc')
            ->first();

        // Als woondossier al bestaat en gegeven is niet meegegeven dan bestaande behouden
        if ($housingFile) {
            $buildingTypeId = isset($data['building_type_id']) ? $data['building_type_id'] : $housingFile->building_type_id;
            $buildYear = isset($data['build_year']) ? $data['build_year'] : $housingFile->build_year;
            $isHouseForSale = isset($data['is_house_for_sale']) ? $data['is_house_for_sale'] : $housingFile->is_house_for_sale;
            $isMonument = isset($data['is_monument']) ? $data['is_monument'] : $housingFile->is_monument;
            $surface = isset($data['surface']) ? $data['surface'] : $housingFile->surface;
            $roofTypeId = isset($data['roof_type_id']) ? $data['roof_type_id'] : $housingFile->roof_type_id;
            $energyLabelId = isset($data['energy_label_id']) ? $data['energy_label_id'] : $housingFile->energy_label_id;
            $floors = isset($data['floors']) ? $data['floors'] : $housingFile->floors;
            $energyLabelStatusId = isset($data['energy_label_status_id']) ? $data['energy_label_status_id'] : $housingFile->energy_label_status_id;
            $numberOfResidents = isset($data['number_of_residents']) ? $data['number_of_residents'] : $housingFile->number_of_residents;
            $revenueSolarPanels = isset($data['revenue_solar_panels']) ? $data['revenue_solar_panels'] : $housingFile->revenue_solar_panels;
            $remark = isset($data['remark']) ? $data['remark'] : $housingFile->remark;
            $remarkCoach = isset($data['remark_coach']) ? $data['remark_coach'] : $housingFile->remark_coach;
            $amountElectricity = isset($data['amount_electricity']) ? $data['amount_electricity'] : $housingFile->amount_electricity;
            $amountGas = isset($data['amount_gas']) ? $data['amount_gas'] : $housingFile->amount_gas;
            $boilerSettingComfortHeatValue = isset($data['boiler_setting_comfort_heat']) ? $data['boiler_setting_comfort_heat'] : $housingFile->boiler_setting_comfort_heat;
        } else {
            $buildingTypeId = isset($data['building_type_id']) ? $data['building_type_id'] : null;
            $buildYear = isset($data['build_year']) ? $data['build_year'] : null;
            $isHouseForSale = isset($data['is_house_for_sale']) ? $data['is_house_for_sale'] : "2";
            $isMonument = isset($data['is_monument']) ? $data['is_monument'] : "2";
            $surface = isset($data['surface']) ? $data['surface'] : null;
            $roofTypeId = isset($data['roof_type_id']) ? $data['roof_type_id'] : null;
            $energyLabelId = isset($data['energy_label_id']) ? $data['energy_label_id'] : null;
            $floors = isset($data['floors']) ? $data['floors'] : null;
            $energyLabelStatusId = isset($data['energy_label_status_id']) ? $data['energy_label_status_id'] : null;
            $numberOfResidents = isset($data['number_of_residents']) ? $data['number_of_residents'] : 0;
            $revenueSolarPanels = isset($data['revenue_solar_panels']) ? $data['revenue_solar_panels'] : 0;
            $remark = isset($data['remark']) ? $data['remark'] : "";
            $remarkCoach = isset($data['remark_coach']) ? $data['remark_coach'] : "";
            $amountElectricity = isset($data['amount_electricity']) ? $data['amount_electricity'] : null;
            $amountGas = isset($data['amount_gas']) ? $data['amount_gas'] : null;
            $boilerSettingComfortHeatValue = isset($data['boiler_setting_comfort_heat']) ? $data['boiler_setting_comfort_heat'] : null;
        }

        if ($buildingTypeId !== null) {
            $buildingType = BuildingType::find($buildingTypeId);
            if (!$buildingType) {
                $this->log('Er is geen bekende waarde voor woning type meegegeven, default naar "geen"');
                $buildingTypeId = null;
            }
        }

        if ($buildYear !== null) {
            if( !is_numeric($buildYear) || ($buildYear < 1000) || ($buildYear > 3000) ) {
                $this->log('Er is geen geldig bouwjaar (tussen 1000 en 3000) meegegeven, default naar "Onbekend"');
                $buildYear = null;
            }
        }

        // Indien woondossier_koophuis (is_house_for_sale) leeg dan default: 0 = Nee, indien ongeldige waarde: dan default: 2 = Onbekend
        if(!in_array($isHouseForSale, ['0', '1', '2'])) {
            if(empty($isHouseForSale)){
                $isHouseForSale = '0';
                $this->log('Lege waarde voor woondossier_koophuis meegegeven, default naar "Nee"');
            } else {
                $isHouseForSale = '2';
                $this->log('Geen geldige waarde voor woondossier_koophuis meegegeven, default naar "Onbekend"');
            }
        }
        // Indien woondossier_monument (is_monument) leeg dan default: 0 = Nee, indien ongeldige waarde: dan default: 2 = Onbekend
        if(!in_array($isMonument, ['0', '1', '2'])) {
            if(empty($isMonument)){
                $isMonument = '0';
                $this->log('Lege waarde voor woondossier_monument meegegeven, default naar "Nee"');
            } else {
                $isMonument = '2';
                $this->log('Geen geldige waarde voor woondossier_monument meegegeven, default naar "Onbekend"');
            }
        }

        if($surface !== null && !is_numeric($surface)) {
            $this->log('Waarde woondossier_gebruiksoppervlakte is niet numeriek, default naar "Onbekend"');
            $surface = null;
        }

        if($roofTypeId !== null) {
            $rofeType = RoofType::find($roofTypeId);
            if (!$rofeType) {
                $this->log('Er is geen bekende waarde voor dak type meegegeven, default naar "geen"');
                $roofTypeId = null;
            }
        }

        if($energyLabelId !== null){
            $eneryLabel = EnergyLabel::find($energyLabelId);
            if (!$eneryLabel) {
                $this->log('Er is geen bekende waarde voor energie label meegegeven, default naar "geen"');
                $energyLabelId = null;
            }
        }

        if($floors !== null && !is_numeric($floors)) {
            $this->log('Waarde woondossier_aantal_bouwlagen is niet numeriek, default naar "Onbekend"');
            $floors = null;
        }

        if($energyLabelStatusId !== null) {
            $eneryLabelStatus = EnergyLabelStatus::find($energyLabelStatusId);
            if (!$eneryLabelStatus) {
                $this->log('Er is geen bekende waarde voor status energie label meegegeven, default naar "geen"');
                $energyLabelStatusId = null;
            }
        }

        if($numberOfResidents !== null && !is_numeric($numberOfResidents)) {
            $this->log('Waarde woondossier_aantal_bouwlagen is niet numeriek, default naar 0');
            $numberOfResidents = 0;
        }

        if($revenueSolarPanels !== null && !is_numeric($revenueSolarPanels)) {
            $this->log('Waarde woondossier_aantal_bouwlagen is niet numeriek, default naar 0');
            $revenueSolarPanels = 0;
        }

        if($boilerSettingComfortHeatValue !== null) {
            $boilerSettingComfortHeat = HousingFileHoomHousingStatus::where('external_hoom_short_name', 'boiler-setting-comfort-heat')->where('hoom_status_value', $boilerSettingComfortHeatValue);
            if (!$boilerSettingComfortHeat->exists()) {
                $this->log('Er is geen bekende waarde voor woondossier stooktemperatuur meegegeven, default naar "Weet ik niet"');
                $boilerSettingComfortHeatValue = HousingFileHoomHousingStatus::where('external_hoom_short_name', 'boiler-setting-comfort-heat')->where('hoom_status_value', 'unsure')->first()->hoom_status_value;
            }
        }

        $housingFileSpecificationCampaignId = null;
        if (isset($data['measure_campaign_id'])) {
            $housingFileSpecificationCampaign = Campaign::find($data['measure_campaign_id']);
            if ($housingFileSpecificationCampaign && $housingFileSpecificationCampaign->status_id !== Campaign::STATUS_CLOSED) {
                $this->log('housingFileSpecificationCampaign->id: ' . $housingFileSpecificationCampaign->id );
                $housingFileSpecificationCampaignId = $housingFileSpecificationCampaign->id;
            } else {
                $this->log('Er is geen bekende waarde voor de campagne meegegeven, default naar "geen"');
            }
        }

//        $measures = Measure::whereIn('id', explode(',', $data['measure_ids']))->get();
        $measures = [];
        $measuresIds = isset($data['measure_ids']) ? explode(',', $data['measure_ids']) : null;
        if($measuresIds) {
            foreach ($measuresIds as $measuresId) {
                $measureFound = Measure::find($measuresId);
                if ($measureFound) {
                    $measures[] = $measureFound;
//                    $this->log('Woondossier maatregel id ' . $measuresId . ' gevonden!');
                } else {
                    $this->log('Woondossier maatregel id ' . $measuresId . ' niet gevonden!');
                }
            }
        } else {
//            $this->log('Geen maatregelen ids meegeven bij woondossier !');
        }

        $measureDates = isset($data['measure_dates']) ? explode(',', $data['measure_dates']) : null;
        $measureAnswers = isset($data['measure_answers']) ? explode(',', $data['measure_answers']) : null;
        $measureStatusIds = isset($data['measure_status_ids']) ? explode(',', $data['measure_status_ids']) : null;
        $measureFloorsIds = isset($data['measure_floors_ids']) ? explode(',', $data['measure_floors_ids']) : null;
        $measureSidesids = isset($data['measure_sides_ids']) ? explode(',', $data['measure_sides_ids']) : null;
        $measureTypeBrands = isset($data['measure_type_brands']) ? explode(',', $data['measure_type_brands']) : null;

        if(!$measuresIds){
            if($measureDates || $measureAnswers || $measureStatusIds || $measureFloorsIds || $measureSidesids || $measureTypeBrands){
                $this->log('Wel woondossier maatregelen gegevens meegegeven, maar maatregel ids ontbreken, maatregelen gegevens worden niet verwerkt.');
            }
        } else {
            if($measureDates && count($measureDates) != count($measuresIds)){
                $this->log('Aantal woondossier maatregelen datums realisatie (' . count($measureDates) . ') komt niet overeen met aantal maatregelen ids (' . count($measuresIds) . ').');
            }
            if($measureAnswers && count($measureAnswers) != count($measuresIds)){
                $this->log('Aantal woondossier maatregelen antwoorden (' . count($measureAnswers) . ') komt niet overeen met aantal maatregelen ids (' . count($measuresIds) . ').');
            }
            if($measureStatusIds && count($measureStatusIds) != count($measuresIds)){
                $this->log('Aantal woondossier maatregelen status ids (' . count($measureStatusIds) . ') komt niet overeen met aantal maatregelen ids (' . count($measuresIds) . ').');
            }
            if($measureFloorsIds && count($measureFloorsIds) != count($measuresIds)){
                $this->log('Aantal woondossier maatregelen verdieping ids (' . count($measureFloorsIds) . ') komt niet overeen met aantal maatregelen ids (' . count($measuresIds) . ').');
            }
            if($measureSidesids && count($measureSidesids) != count($measuresIds)){
                $this->log('Aantal woondossier maatregelen zijde ids (' . count($measureSidesids) . ') komt niet overeen met aantal maatregelen ids (' . count($measuresIds) . ').');
            }
            if($measureTypeBrands && count($measureTypeBrands) != count($measuresIds)){
                $this->log('Aantal woondossier maatregelen type merken (' . count($measureTypeBrands) . ') komt niet overeen met aantal maatregelen ids (' . count($measuresIds) . ').');
            }
        }
        // Nog geen woondossier op adres, nieuw aanmaken
        if (!$housingFile) {

            $this->log('Er is geen woondossier gevonden op adres met postcode: ' . ($address->postal_code . ' nummer: ' . $address->number . ' toevoeging: ' . $address->addition ) .'. woondossier aanmaken.');
            $housingFile = HousingFile::create([
                'address_id' =>  $address->id,
                'origin_application' => HousingFileApplication::ECONOBIS,
                'building_type_id' => $buildingTypeId,
                'build_year' => $buildYear,
                'is_house_for_sale' => $isHouseForSale,
                'is_monument' => $isMonument,
                'surface' => $surface,
                'roof_type_id' => $roofTypeId,
                'energy_label_id' => $energyLabelId,
                'floors' => $floors,
                'energy_label_status_id' => $energyLabelStatusId,
                'number_of_residents' => $numberOfResidents,
                'revenue_solar_panels' => $revenueSolarPanels,
                'remark' => $remark,
                'remark_coach' => $remarkCoach,
                'amount_electricity' => $amountElectricity,
                'amount_gas' => $amountGas,
                'boiler_setting_comfort_heat' => $boilerSettingComfortHeatValue,
            ]);
            $this->log("Woondossier met id " . $housingFile->id . " aangemaakt en gekoppeld aan adres id " . $address->id . ".");

            if($measures){
                foreach ($measures as $key=>$measure) {
                    $measureDate = null;
                    $measureAnswer = null;
                    $measureStatusId = null;
                    $measureFloorId = null;
                    $measureSidesid = null;
                    $measureTypeBrand = null;
                    if (isset($measureDates[$key]) && !empty($measureDates[$key])) {
                        $measureDate = $measureDates[$key];
                    }
                    if (isset($measureAnswers[$key]) && !empty($measureAnswers[$key])) {
                        $measureAnswer = $measureAnswers[$key];
                    }
                    if (isset($measureStatusIds[$key]) && !empty($measureStatusIds[$key])) {
                        $measureStatusId = $measureStatusIds[$key];
                    }
                    if (isset($measureFloorsIds[$key]) && !empty($measureFloorsIds[$key])) {
                        $measureFloorId = $measureFloorsIds[$key];
                    }
                    if (isset($measureSidesids[$key]) && !empty($measureSidesids[$key])) {
                        $measureSidesid = $measureSidesids[$key];
                    }
                    if (isset($measureTypeBrands[$key]) && !empty($measureTypeBrands[$key])) {
                        $measureTypeBrand = $measureTypeBrands[$key];
                    }
                    $housingFileSpecification = HousingFileSpecification::create([
                        'housing_file_id' => $housingFile->id,
                        'measure_id' => $measure->id,
                        'measure_date' => $measureDate,
                        'answer' => $measureAnswer,
                        'status_id' => $measureStatusId,
                        'floor_id' => empty(trim($measureFloorId)) ? null : $measureFloorId,
                        'side_id' => empty(trim($measureSidesid)) ? null : $measureSidesid,
                        'type_brand' => $measureTypeBrand,
                        'campaign_id' => $housingFileSpecificationCampaignId,
                    ]);
//                    $this->log("Woondossier met id " . $housingFile->id . " en maatregel met id " . $measure->id . " nieuw aangemaakt met id: " . $housingFileSpecification->id . ".");
                }
            } else {
                $this->log("Er zijn geen maatregelen opgenomen voor woondossier.");
            }

            return $housingFile;
        } else {
            $this->log('Er is een woondossier met ' . $housingFile->id . ' gevonden op adres met postcode: ' . ($address->postal_code . ' nummer: ' . $address->number . ' toevoeging: ' . $address->addition ) .'. woondossier bijwerken.');

            $housingFile->update([
                'building_type_id' => $buildingTypeId,
                'build_year' => $buildYear,
                'is_house_for_sale' => $isHouseForSale,
                'is_monument' => $isMonument,
                'surface' => $surface,
                'roof_type_id' => $roofTypeId,
                'energy_label_id' => $energyLabelId,
                'floors' => $floors,
                'energy_label_status_id' => $energyLabelStatusId,
                'number_of_residents' => $numberOfResidents,
                'revenue_solar_panels' => $revenueSolarPanels,
                'remark' => $remark,
                'remark_coach' => $remarkCoach,
                'amount_electricity' => $amountElectricity,
                'amount_gas' => $amountGas,
                'boiler_setting_comfort_heat' => $boilerSettingComfortHeatValue,
            ]);
            $this->log("Woondossier met id " . $housingFile->id . " is gewijzigd voor adres id " . $address->id . ".");

            if(isset($measures)){
                foreach ($measures as $key=>$measure) {
                    $measureDate = null;
                    $measureAnswer = null;
                    $measureStatusId = null;
                    $measureFloorId = null;
                    $measureSidesid = null;
                    $measureTypeBrand = null;
                    if (isset($measureDates[$key]) && !empty($measureDates[$key])) {
                        $measureDate = $measureDates[$key];
                    }
                    if (isset($measureAnswers[$key]) && !empty($measureAnswers[$key])) {
                        $measureAnswer = $measureAnswers[$key];
                    }
                    if (isset($measureStatusIds[$key]) && !empty($measureStatusIds[$key])) {
                        $measureStatusId = $measureStatusIds[$key];
                    }
                    if (isset($measureFloorsIds[$key]) && !empty($measureFloorsIds[$key])) {
                        $measureFloorId = $measureFloorsIds[$key];
                    }
                    if (isset($measureSidesids[$key]) && !empty($measureSidesids[$key])) {
                        $measureSidesid = $measureSidesids[$key];
                    }
                    if (isset($measureTypeBrands[$key]) && !empty($measureTypeBrands[$key])) {
                        $measureTypeBrand = $measureTypeBrands[$key];
                    }
                    $housingFileSpecification = HousingFileSpecification::where('housing_file_id', $housingFile->id)->where('measure_id', $measure->id)->first();
                    if(!$housingFileSpecification) {
                        $housingFileSpecification = HousingFileSpecification::create([
                            'housing_file_id' => $housingFile->id,
                            'measure_id' => $measure->id,
                            'measure_date' => $measureDate,
                            'answer' => $measureAnswer,
                            'status_id' => $measureStatusId,
                            'floor_id' => empty(trim($measureFloorId)) ? null : $measureFloorId,
                            'side_id' => empty(trim($measureSidesid)) ? null : $measureSidesid,
                            'type_brand' => $measureTypeBrand,
                            'campaign_id' => $housingFileSpecificationCampaignId,
                        ]);
//                        $this->log("Woondossierspecificatie met woondossier id " . $housingFile->id . " en maatregel id " . $measure->id . " nieuw aangemaakt met id: " . $housingFileSpecification->id . ".");
                    } else {
                        $housingFileSpecification->update([
                            'measure_date' => isset($data['measure_dates']) ? $measureDate : $housingFileSpecification->measure_date,
                            'answer' => isset($data['measure_answers']) ? $measureAnswer : $housingFileSpecification->answer,
                            'status_id' => isset($data['measure_status_ids']) ? $measureStatusId : $housingFileSpecification->status_id,
                            'floor_id' => isset($data['measure_floors_ids']) ? (empty(trim($measureFloorId)) ? null : $measureFloorId) : $housingFileSpecification->floor_id,
                            'side_id' => isset($data['measure_sides_ids']) ? (empty(trim($measureSidesid)) ? null : $measureSidesid) : $housingFileSpecification->side_id,
                            'type_brand' => isset($data['measure_type_brands']) ? $measureTypeBrand : $housingFileSpecification->type_brand,
                            'campaign_id' => isset($data['measure_campaign_id']) ? $housingFileSpecificationCampaignId : $housingFileSpecification->campaign_id,
                        ]);
//                        $this->log("Woondossierspecificatie met woondossier id " . $housingFile->id . " en maatregel id " . $measure->id . " gewijzigd voor id: " . $housingFileSpecification->id . ".");
                    }
                }
            } else {
                $this->log("Er zijn geen maatregelen opgenomen voor woondossier.");
            }

            return $housingFile;
        }
    }

    protected function addParticipationToContact(Contact $contact, array $data, Webform $webform )
    {
        if (!$data['project_id']) {
            return null;
        }

        $guard = new WebformActionGuard();
        $guard->assertAllowed($webform, WebformActionCode::PARTICIPATION_CREATE, [
            'status_id' => $data['participation_mutation_status_id'],
        ]);

        if ($data['project_id']) {
            $this->log('Er is een project meegegeven, participatie aanmaken.');
            $project = Project::find($data['project_id']);
            if (!$project) $this->error('Er is een ongeldige waarde voor project meegegeven.');

            // Check address
            if (!$contact->addressForPostalCodeCheck) {
                $note = "Webformulier " . $this->webform->name . ".\n\n";
                $note .= "Deelname kan niet worden aangemaakt voor contact "
                    . $this->contact->full_name . " (" . $this->contact->number . ") "
                    . "omdat er geen adres beschikbaar is.";

                $this->addTaskCheckContact($this->responsibleIds, $this->contact, $this->webform, $note);

                $this->log('Deelname kan niet worden aangemaakt: geen adres beschikbaar.');
                return null;
            }

            if($contact->addressForPostalCodeCheck){
                $addressHelper = new AddressHelper($contact, $contact->addressForPostalCodeCheck);
                $checkAddressOk = $addressHelper->checkAddress($project->id, false);
                if(!$checkAddressOk){
                    $note = "Webformulier " . $this->webform->name . ".\n\n";
                    $note .= "Deelname kan niet worden aangemaakt voor contact " . $this->contact->full_name . " (" . $this->contact->number . ")  vanwege volgende fouten:\n";
                    $note .= implode("\n", $addressHelper->messages);

                    $this->addTaskCheckContact($this->responsibleIds, $this->contact, $this->webform, $note);

                    $this->log('Deelname kan niet worden aangemaakt vanwege volgende fouten:');
                    $this->log(implode(';', $addressHelper->messages));
                    return null;
                }
            }

            if ($project->projectType->code_ref === 'energy_community') {
                $addressHelper = new AddressHelper($contact, $contact->addressForPostalCodeCheck);

                $duplicateMessage = $addressHelper->checkDuplicateEnergyCommunityParticipation($project);

                if ($duplicateMessage !== null) {
                    $note = "Webformulier " . $this->webform->name . ".\n\n";
                    $note .= "Deelname kan niet worden aangemaakt voor contact "
                        . $this->contact->full_name . " (" . $this->contact->number . ") "
                        . "vanwege de volgende fout:\n";
                    $note .= $duplicateMessage;

                    $this->addTaskCheckContact($this->responsibleIds, $this->contact, $this->webform, $note);

                    $this->log('EG-deelname kan niet worden aangemaakt: ' . $duplicateMessage);

                    return null;
                }
            }

            // Voor aanmaak van Participant Mutations wordt created by and updated by via ParticipantMutationObserver altijd bepaald obv Auth::id
            // Die moeten we eerst even setten als we dus hier vanuit webform komen.
            $responsibleUser = User::find($webform->responsible_user_id);

            if($responsibleUser){
                $responsibleUser->occupation = '@webform-update@';
                Auth::setUser($responsibleUser);
                $this->log('Deelname mutatie verantwoordelijke gebruiker : ' . $webform->responsible_user_id);
            }else{
                $responsibleTeam = Team::find($webform->responsible_team_id);
                if($responsibleTeam && $responsibleTeam->users ){
                    $teamFirstUser = $responsibleTeam->users->first();
                    $teamFirstUser->occupation = '@webform-update@';
                    Auth::setUser($teamFirstUser);
                    $this->log('Deelname mutatie verantwoordelijke gebruiker : ' . $teamFirstUser->id);
                }else{
                    $this->log('Deelname mutatie verantwoordelijke gebruiker : onbekend');
                }
            }

            $ibanPayout = $this->checkIban($data['iban_payout'], 'participatie.');
            $projectTypeCodeRef = $project->projectType->code_ref;
            $payoutTypeId = null;
            switch($projectTypeCodeRef){
                case 'loan' :
                    $payoutType = ParticipantProjectPayoutType::find($data['payout_type_id']);
                    if (!$payoutType) {
                        $payoutType = ParticipantProjectPayoutType::where('code_ref', 'account')->first();
                        $this->log('Geen bekende waarde voor deelname uitkeren op meegegeven, default naar '
                            . $payoutType->value('name') . '.');
                    }
                    $payoutTypeId = $payoutType->id;
                    break;
                case 'obligation' :
                    $payoutTypeId = ParticipantProjectPayoutType::where('code_ref', 'account')->value('id');
                    break;
            }

            $participation = ParticipantProject::create([
                'created_with' => 'webform',
                'contact_id' => $contact->id,
                'address_id' => $contact->addressForPostalCodeCheck->id,
                'project_id' => $project->id,
                'iban_payout' => $ibanPayout,
                'iban_payout_attn' => $data['iban_payout_attn'],
                'power_kwh_consumption' => $data['power_kwh_consumption'] == '' ? 0 : $data['power_kwh_consumption'],
                'type_id' => $payoutTypeId,
                'did_accept_agreement' => (bool)$data['did_accept_agreement'],
                'date_did_accept_agreement' => Carbon::make($data['date_did_accept_agreement']),
                'did_understand_info' => (bool)$data['did_understand_info'],
                'date_did_understand_info' => Carbon::make($data['date_did_understand_info']),
            ]);

            $this->log('Participatie aangemaakt met id ' . $participation->id . '.');

            $status = ParticipantMutationStatus::find($data['participation_mutation_status_id']);
            if (!$status) {
                $status = ParticipantMutationStatus::where('code_ref', 'interest')->first();
                $this->log('Geen bekende waarde voor participatie status id meegegeven, default naar ' . $status->name . '.');
            }

            $dateInterest = null;
            $amountInterest = null;
            $quantityInterest = null;
            $dateOption = null;
            $amountOption = null;
            $quantityOption = null;
            $dateGranted = null;
            $amountGranted = null;
            $quantityGranted = null;
            $dateFinal = null;
            $amountFinal = null;
            $quantityFinal = null;
            $participation_mutation_date = $data['participation_mutation_date'] ?: Carbon::today()->format('Y-m-d');
            $participation_mutation_amount = $data['participation_mutation_amount'] ?: null;
            $participation_mutation_quantity = $data['participation_mutation_quantity'] ?: null;

            if ($projectTypeCodeRef === 'energy_community') {
                if ((string) $participation_mutation_quantity !== '1') {
                    $this->log('EG-deelname: aantal ontbreekt of is ongelijk aan 1, aantal 1 gebruikt.');
                }

                $participation_mutation_quantity = 1;
            }

            switch($status->code_ref){
                case 'interest' :
                    $dateInterest = $participation_mutation_date;
                    if($projectTypeCodeRef == 'loan'){
                        $amountInterest = $participation_mutation_amount;
                    } else {
                        $quantityInterest = $participation_mutation_quantity;
                    }
                    break;
                case 'option' :
                    $dateOption = $participation_mutation_date;
                    if($projectTypeCodeRef == 'loan'){
                        $amountOption = $participation_mutation_amount;
                    } else {
                        $quantityOption = $participation_mutation_quantity;
                    }
                    break;
                case 'granted' :
                    $dateGranted = $participation_mutation_date;
                    if($projectTypeCodeRef == 'loan'){
                        $amountGranted = $participation_mutation_amount;
                    } else {
                        $quantityGranted = $participation_mutation_quantity;
                    }
                    break;
                case 'final' :
                    $dateFinal = $participation_mutation_date;
                    if($projectTypeCodeRef == 'loan'){
                        $amountFinal = $participation_mutation_amount;
                    } else {
                        $quantityFinal = $participation_mutation_quantity;
                    }
                    break;
            }

            $participantMutation = ParticipantMutation::create([
                'participation_id' => $participation->id,
                'created_with' => 'webform',
                'type_id' => ParticipantMutationType::where('project_type_id', $project->project_type_id)
                    ->where('code_ref', $projectTypeCodeRef === 'energy_community' ? 'participation' : 'first_deposit')
                    ->value('id'),
                'status_id' => $status->id,
                'payment_reference' => $data['participation_mutation_payment_reference'],
                'date_payment' => Carbon::make($data['participation_mutation_date_payment']),
                'date_contract_retour' => Carbon::make($data['participation_mutation_date_contract_retour']),
                'amount' => $projectTypeCodeRef == 'loan' ? $participation_mutation_amount : null,
                'quantity' => $participation_mutation_quantity,
                'date_interest' => $dateInterest,
                'amount_interest' => $amountInterest,
                'quantity_interest' => $quantityInterest,
                'date_option' => $dateOption,
                'amount_option' => $amountOption,
                'quantity_option' => $quantityOption,
                'date_granted' => $dateGranted,
                'amount_granted' => $amountGranted,
                'quantity_granted' => $quantityGranted,
                'date_entry' => $dateFinal,
                'amount_final' => $amountFinal,
                'quantity_final' => $quantityFinal,
            ]);

            $this->log('Participant mutation aangemaakt met id ' . $participantMutation->id . '.');

            $participantMutationController = new ParticipantMutationController();
            $transactionCostsAmount = $participantMutationController->calculationTransactionCosts($participantMutation);
            $participantMutation->transaction_costs_amount = $transactionCostsAmount;

            $this->log('Transactiekosten bepaald op:  ' . $transactionCostsAmount . '.');

            // Recalculate dependent data in participantProject
            $participantMutation->participation->calculator()->run()->save();
            $this->log('Participant project bijgewerkt met id ' . $participantMutation->participation->id . '.');

            // Recalculate dependent data in project
            $participantMutation->participation->project->calculator()->run()->save();
            $this->log('Project bijgewerkt met id ' . $participantMutation->participation->project->id . '.');

            return $participation;
        } else {
            $this->log('Er is geen project meegegeven, geen participatie aanmaken.');
            return null;
        }
    }

    protected function addContactToGroup(array $data, Contact $contact, $ownerAndResponsibleUser)
    {
        if ($data['group_name']) {
            $this->log('Er is een contact groep meegegeven, groep koppelen.');

            $contactGroup = ContactGroup::where('name', $data['group_name'])->first();

            if (!$contactGroup) {
                $this->log('Groep met naam ' . $data['group_name'] . ' is niet gevonden, geen groep gekoppeld.');
                return;
            }

            if ($contactGroup->type_id !== ContactGroupType::STATIC) {
                $this->log('Een contact kan alleen aan een statische groep worden gekoppeld, geen groep gekoppeld.');
                return;
            }

            if ($contactGroup->contacts()->where('contact_id', $contact->id)->exists()) {
                $this->log('Groep ' . $data['group_name'] . ' al gekoppeld aan: ' . $contact->id);
            } else {
                $contactGroup->contacts()->syncWithoutDetaching([$contact->id => ['member_created_at' => \Illuminate\Support\Carbon::now(), 'member_to_group_since' => Carbon::now()]]);

                $this->contactGroup = $contactGroup;
                $this->log('Contact ' . $contact->id . ' aan groep ' . $data['group_name'] . ' gekoppeld.');

                if ($contactGroup->laposta_list_id) {
                    Auth::setUser($ownerAndResponsibleUser);
                    $this->log('Laposta contact groep verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);
                    $lapostaMemberHelper = new LapostaMemberHelper($contactGroup, $contact, false);
                    $lapostaMemberId = $lapostaMemberHelper->createMember();
                    $this->log('Contact ' . $contact->id . ' als laposta relatie ' . $lapostaMemberId . ' aangemaakt.');
                }

                if ($contactGroup->send_email_new_contact_link) {
                    $this->contactIdToEmailNewContactToGroup = $contact->id;
                    $this->processEmailNewContactToGroup = true;
                }
                if ($contactGroup->inspection_person_type_id != null) {
                    $contact->inspection_person_type_id = $contactGroup->inspection_person_type_id;
                    $contact->save();
                }
            }
        }

        if ($data['contact_group_ids']) {
            $contactGroups = ContactGroup::whereIn('id', explode(',', $data['contact_group_ids']))->get();
            if ($contactGroups->count() > 0) {
                $this->log('Er is/zijn 1 of meerdere contactgroep(en) meegegeven, groep(en) koppelen.');

                foreach ($contactGroups as $contactGroup) {
                    if ($contactGroup->type_id !== ContactGroupType::STATIC) {
                        $this->log('Een contact kan alleen aan een statische groep worden gekoppeld, groep ' . $contactGroup->name . ' niet gekoppeld aan contact ' . $contact->id . '.');
                    } else {
                        if ($contactGroup->contacts()->where('contact_id', $contact->id)->exists()) {
                            $this->log('Groep ' . $contactGroup->name . ' al gekoppeld aan: ' . $contact->id);
                        } else {
                            $contactGroup->contacts()->syncWithoutDetaching([$contact->id => ['member_created_at' => \Illuminate\Support\Carbon::now(), 'member_to_group_since' => Carbon::now()]]);
                            $this->log('Contact ' . $contact->id . ' aan groep ' . $contactGroup->name . ' gekoppeld.');

                            if ($contactGroup->laposta_list_id) {
                                Auth::setUser($ownerAndResponsibleUser);
                                $this->log('Laposta contact groep verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);
                                $lapostaMemberHelper = new LapostaMemberHelper($contactGroup, $contact, false);
                                $lapostaMemberId = $lapostaMemberHelper->createMember();
                                $this->log('Contact ' . $contact->id . ' als laposta relatie ' . $lapostaMemberId . ' aangemaakt.');
                            }

                            if ($contactGroup->send_email_new_contact_link) {
                                $this->contactIdToEmailNewContactToGroup = $contact->id;
                                $this->processEmailNewContactToGroup = true;
                            }
                            if ($contactGroup->inspection_person_type_id != null) {
                                $contact->inspection_person_type_id = $contactGroup->inspection_person_type_id;
                                $contact->save();
                            }
                        }
                    }
                }
                $this->contactGroups = $contactGroups;
            } else {
                $this->log('Er is geen contact groep meegegeven, geen groep koppelen.');
            }
        }

        if (!$data['group_name'] && !$data['contact_group_ids']) {
            $this->log('Er is geen contact groep meegegeven, geen groep koppelen.');
        }
    }


    protected function addExistingContactpersonToGroup(
        array $data,
        Contact $organisationContact,
        User $ownerAndResponsibleUser
    ) {
        // Alleen verwerken als er contactgroepen voor de contactpersoon zijn opgegeven.
        if (
            empty($data['group_name_contactperson']) &&
            empty($data['contact_group_ids_contactperson'])
        ) {
            return;
        }

        $emailAddress = trim($data['email_address'] ?? '');

        $this->log(
            'Contactgroep(en) contactpersoon meegegeven bij bestaande organisatie '
            . $organisationContact->id . '.'
        );

        $reason = null;
        $matchingContactIds = collect();

        if ($emailAddress === '') {
            $reason = 'Er is geen e-mailadres meegegeven.';
        } else {
            // Zoek personen die via een actieve occupation aan deze organisatie gekoppeld zijn.
            $linkedContactIds = OccupationContact::where(
                'primary_contact_id',
                $organisationContact->id
            )
                ->where(function ($query) {
                    $query->whereNull('start_date')
                        ->orWhereDate('start_date', '<=', Carbon::today());
                })
                ->where(function ($query) {
                    $query->whereNull('end_date')
                        ->orWhereDate('end_date', '>=', Carbon::today());
                })
                ->pluck('contact_id')
                ->unique();

            if ($linkedContactIds->isEmpty()) {
                $reason = 'Er zijn geen actieve personen aan deze organisatie gekoppeld.';
            } else {
                // Match uitsluitend op e-mailadres en voorkom dubbele personen.
                $matchingContactIds = Contact::whereIn('id', $linkedContactIds)
                    ->whereHas('person')
                    ->whereHas('emailAddresses', function ($query) use ($emailAddress) {
                        $query->whereRaw('LOWER(TRIM(email)) = ?', [mb_strtolower($emailAddress)]);
                    })
                    ->pluck('id')
                    ->unique();

                if ($matchingContactIds->isEmpty()) {
                    $reason = 'Geen gekoppelde persoon gevonden met dit e-mailadres.';
                } elseif ($matchingContactIds->count() > 1) {
                    $reason = 'Meerdere gekoppelde personen gevonden met dit e-mailadres.';
                }
            }
        }

        // Precies één bestaande contactpersoon gevonden.
        if ($reason === null) {
            $contactPerson = Contact::find($matchingContactIds->first());

            $this->log(
                'Bestaande contactpersoon gevonden: contact '
                . $contactPerson->id . '.'
            );

            $this->addContactToGroupContactperson(
                $data,
                $contactPerson,
                $ownerAndResponsibleUser
            );

            return;
        }

        // Geen eenduidige match: controletaak aanmaken.
        $this->log('Controle contactpersoon noodzakelijk: ' . $reason);

        $name = trim(
            ($data['first_name'] ?? '') . ' '
            . ($data['last_name_prefix'] ?? '') . ' '
            . ($data['last_name'] ?? '')
        );

        $note = 'Controle contactpersoon webformulier.' . "\n"
            . 'Reden: ' . $reason . "\n"
            . 'Organisatie contact-ID: ' . $organisationContact->id . "\n"
            . 'Naam contactpersoon: ' . $name . "\n"
            . 'E-mailadres: ' . $emailAddress . "\n"
            . 'Groepnaam: ' . ($data['group_name_contactperson'] ?? '') . "\n"
            . 'Groep-ID(s): ' . ($data['contact_group_ids_contactperson'] ?? '');

        $this->addTaskCheckContact(
            $this->responsibleIds,
            $organisationContact,
            $this->webform,
            $note
        );
    }

    protected function addContactToGroupContactperson(array $data, Contact $contact, $ownerAndResponsibleUser)
    {
        if ($data['group_name_contactperson']) {
            $this->log('Er is een contact groep contactpersoon meegegeven, groep koppelen aan de persoon.');

            $contactGroup = ContactGroup::where('name', $data['group_name_contactperson'])->first();

            if (!$contactGroup) {
                $this->log('Groep met naam ' . $data['group_name_contactperson'] . ' is niet gevonden, geen groep gekoppeld.');
            } elseif ($contactGroup->type_id !== ContactGroupType::STATIC) {
                $this->log('Een contact kan alleen aan een statische groep worden gekoppeld, geen groep gekoppeld.');
            } elseif ($contactGroup->contacts()->where('contact_id', $contact->id)->exists()) {
                $this->log('Groep ' . $data['group_name_contactperson'] . ' al gekoppeld aan: ' . $contact->id);
            } else {
                $contactGroup->contacts()->syncWithoutDetaching([
                    $contact->id => [
                        'member_created_at' => \Illuminate\Support\Carbon::now(),
                        'member_to_group_since' => Carbon::now()
                    ]
                ]);

                $this->contactGroup = $contactGroup;
                $this->log('Contact ' . $contact->id . ' aan groep ' . $data['group_name_contactperson'] . ' gekoppeld.');

                if ($contactGroup->laposta_list_id) {
                    Auth::setUser($ownerAndResponsibleUser);
                    $this->log('Laposta contact groep verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);
                    $lapostaMemberHelper = new LapostaMemberHelper($contactGroup, $contact, false);
                    $lapostaMemberId = $lapostaMemberHelper->createMember();
                    $this->log('Contact ' . $contact->id . ' als laposta relatie ' . $lapostaMemberId . ' aangemaakt.');
                }

                if ($contactGroup->send_email_new_contact_link) {
                    $this->contactIdToEmailNewContactPersonToGroup = $contact->id;
                    $this->contactGroupIdsToEmailNewContactPersonToGroup[$contactGroup->id] = $contactGroup->id;
                    $this->processEmailNewContactPersonToGroup = true;
                }

                if ($contactGroup->inspection_person_type_id != null) {
                    $contact->inspection_person_type_id = $contactGroup->inspection_person_type_id;
                    $contact->save();
                }
            }
        }

        if ($data['contact_group_ids_contactperson']) {
            $contactGroups = ContactGroup::whereIn(
                'id',
                explode(',', $data['contact_group_ids_contactperson'])
            )->get();

            if ($contactGroups->count() > 0) {
                $this->log('Er is/zijn 1 of meerdere contactgroep(en) contactpersoon meegegeven, groep(en) koppelen aan de persoon.');

                foreach ($contactGroups as $contactGroup) {
                    if ($contactGroup->type_id !== ContactGroupType::STATIC) {
                        $this->log(
                            'Een contact kan alleen aan een statische groep worden gekoppeld, groep '
                            . $contactGroup->name
                            . ' niet gekoppeld aan contact '
                            . $contact->id
                            . '.'
                        );
                    } else {
                        if ($contactGroup->contacts()->where('contact_id', $contact->id)->exists()) {
                            $this->log('Groep ' . $contactGroup->name . ' al gekoppeld aan: ' . $contact->id);
                        } else {
                            $contactGroup->contacts()->syncWithoutDetaching([
                                $contact->id => [
                                    'member_created_at' => \Illuminate\Support\Carbon::now(),
                                    'member_to_group_since' => Carbon::now()
                                ]
                            ]);

                            $this->log('Contact ' . $contact->id . ' aan groep ' . $contactGroup->name . ' gekoppeld.');

                            if ($contactGroup->laposta_list_id) {
                                Auth::setUser($ownerAndResponsibleUser);
                                $this->log('Laposta contact groep verantwoordelijke gebruiker (zelfde als eigenaar) : ' . $ownerAndResponsibleUser->id);
                                $lapostaMemberHelper = new LapostaMemberHelper($contactGroup, $contact, false);
                                $lapostaMemberId = $lapostaMemberHelper->createMember();
                                $this->log('Contact ' . $contact->id . ' als laposta relatie ' . $lapostaMemberId . ' aangemaakt.');
                            }

                            if ($contactGroup->send_email_new_contact_link) {
                                $this->contactIdToEmailNewContactPersonToGroup = $contact->id;
                                $this->contactGroupIdsToEmailNewContactPersonToGroup[$contactGroup->id] = $contactGroup->id;
                                $this->processEmailNewContactPersonToGroup = true;
                            }

                            if ($contactGroup->inspection_person_type_id != null) {
                                $contact->inspection_person_type_id = $contactGroup->inspection_person_type_id;
                                $contact->save();
                            }
                        }
                    }
                }

                $this->contactGroups = $contactGroups;
            }
        }

        if (!$data['group_name_contactperson'] && !$data['contact_group_ids_contactperson']) {
            $this->log('Er is geen contact groep contactpersoon meegegeven, geen groep koppelen aan de persoon.');
        }
    }

    protected function addContactToOccupations(array $data, Contact $contact, $ownerAndResponsibleUser)
    {

        if (!$data['occupation_contact_id'] || !$data['occupation_id']) {
            $this->log('Er is geen contact voor verbinding en/of verbinding type meegegeven, geen verbinding maken.');
            return;
        }

        $this->log('Er is een verbinding met contact en verbinding type meegegeven, verbinding maken.');

        $occupationContact = Contact::where('id', $data['occupation_contact_id'])->first();
        if (!$occupationContact) {
            $this->log('Contact voor verbinding met id ' . $data['occupation_contact_id'] . ' is niet gevonden, geen verbinding gemaakt.');
            return;
        }

        $occuptation = Occupation::where('id', $data['occupation_id'])->first();
        if (!$occuptation) {
            $this->log('Verbinding type met id ' . $data['occupation_id'] . ' is niet gevonden, geen verbinding gemaakt.');
            return;
        }

        // indien contact organisatie is en verbinding met contact is persoon, dan switchen primary en secondary contact
        if ($contact->type_id === ContactType::ORGANISATION && $occupationContact->type_id === ContactType::PERSON) {
            $primaryContact = $contact;
            $secondaryContact = $occupationContact;
        } else {
            $primaryContact = $occupationContact;
            $secondaryContact = $contact;
        }


        $occuptationContactExists = OccupationContact::where('occupation_id', $occuptation->id)
            ->where('primary_contact_id', $primaryContact->id)
            ->where('contact_id', $secondaryContact->id)
            ->exists();
        if ($occuptationContactExists) {
            $this->log('Verbinding type '. $occuptation->primary_occupation . ' voor contact ' . $primaryContact->full_name . ' met contact ' . $secondaryContact->full_name_fnf. ' bestaat al.');
            return;
        }

        // Nieuwe verbinding maken
        OccupationContact::create([
            'occupation_id' => $occuptation->id,
            'primary_contact_id' => $primaryContact->id,
            'contact_id' => $secondaryContact->id,
            'primary' => false,
        ]);

        $this->log('Verbinding type '. $occuptation->primary_occupation . ' voor contact ' . $primaryContact->full_name . ' met contact ' . $secondaryContact->full_name_fnf. ' gemaakt.');

    }

    protected function doProcessEmailNewContactToGroup(array $data)
    {
        $contactToEmailNewContactGroup = Contact::find($this->contactIdToEmailNewContactToGroup);
        if ($data['group_name']) {
            $contactGroup = ContactGroup::where('name', $data['group_name'])->first();
            if($contactGroup->send_email_new_contact_link){
                $contactGroupHelper = new ContactGroupHelper($contactGroup, $contactToEmailNewContactGroup);
                $processed = $contactGroupHelper->processEmailNewContactToGroup();
                if($processed){
                    $this->log('Email verzonden naar ' . $this->contactIdToEmailNewContactToGroup);
                }
            }
        }

        if($data['contact_group_ids']){
            $contactGroups = ContactGroup::whereIn('id', explode(',', $data['contact_group_ids']))->get();
            foreach ($contactGroups as $contactGroup)
            {
                if ($contactGroup->send_email_new_contact_link) {
                    $contactGroupHelper = new ContactGroupHelper($contactGroup, $contactToEmailNewContactGroup);
                    $processed = $contactGroupHelper->processEmailNewContactToGroup();
                    if ($processed) {
                        $this->log('Email verzonden naar ' . $this->contactIdToEmailNewContactToGroup);
                    }
                }
            }
        }
    }

    protected function doProcessEmailNewContactPersonToGroup()
    {
        $contactPersonToEmailNewContactGroup = Contact::find(
            $this->contactIdToEmailNewContactPersonToGroup
        );

        if (!$contactPersonToEmailNewContactGroup) {
            return;
        }

        foreach ($this->contactGroupIdsToEmailNewContactPersonToGroup as $contactGroupId) {
            $contactGroup = ContactGroup::find($contactGroupId);

            if (!$contactGroup || !$contactGroup->send_email_new_contact_link) {
                continue;
            }

            $contactGroupHelper = new ContactGroupHelper(
                $contactGroup,
                $contactPersonToEmailNewContactGroup
            );

            $processed = $contactGroupHelper->processEmailNewContactToGroup();

            if ($processed) {
                $this->log(
                    'Email verzonden naar '
                    . $this->contactIdToEmailNewContactPersonToGroup
                );
            }
        }
    }

    protected function addTaskToContact(Contact $contact, array $responsibleIds, array $data, Webform $webform, Intake $intake = null, HousingFile $housingFile = null, ParticipantProject $participation = null, Order $order = null)
    {
        // Default date planned finish
        $datePlannedFinish = null;

        // When date planned finish filled in
        if($data['date_planned_finish']) {
            // Default requested date planned finish
            $datePlannedFinish = Carbon::make($data['date_planned_finish']);
        }
        // When days planned finish filled in
        elseif(strlen( $data['days_planned_finish'] ) > 0) {
            // Default today + requested days planned finish
            $today = Carbon::today();
            $datePlannedFinish = $today->addDays((int) $data['days_planned_finish']);
            $this->log('Datum einddatum bepaald op : ' . $datePlannedFinish);
        }

        // When date of days planned finish was requested
        if($datePlannedFinish)
        {
            // Only dates in future allowed. If not, then change date planned finish to tomorrow.
            if($datePlannedFinish < Carbon::tomorrow())
            {
                $datePlannedFinish = Carbon::tomorrow();
                $this->log('Gewijzigd naar datum morgen: ' . $datePlannedFinish);
            }
            $this->log('Dagcode van de week: ' . $datePlannedFinish->dayOfWeekIso );
            // If date planned finish in weekend, then change date to first monday after date planned finish.
            if($datePlannedFinish->dayOfWeekIso > 5 )
            {
                $monday = $datePlannedFinish->startOfWeek();
                $datePlannedFinish = $monday->addWeek(1);
                $this->log('Gewijzigd naar datum eerst volgende maandag: ' . $datePlannedFinish);
            }

        }

        $opportunityForTaskId = null;
        if($this->opportunityForTask) {
            $opportunityForTaskId = $this->opportunityForTask->id;
        }

        if($intake){
            // Opmerking intake
            $note = $webform->name . " - Nieuwe intake.\n";

            if(count($intake->reasons)>0) {
                $note .= "Gekoppeld aan motivaties: " . ( implode(', ', $intake->reasons->pluck('name' )->toArray() ) ) . ".\n";
            }

            if(count($intake->sources)>0) {
                $note .= "Gekoppeld aan aanmeldingsbronnen: " . ( implode(', ', $intake->sources->pluck('name' )->toArray() ) ) . ".\n";
            }

            if(count($intake->measuresRequested)>0) {
                $note .= "Gekoppeld aan interesses: " . ( implode(', ', $intake->measuresRequested->pluck('name' )->toArray() ) ) . ".\n";
            }
            if(count($intake->opportunities)>0) {
                foreach($intake->opportunities as $opportunity){
                    if(count($opportunity->measures)>0){
                        $note .= "Met kans maatregelen specifiek: " . ( implode(', ', $opportunity->measures->pluck('name' )->toArray() ) ) . ".\n";
                    }else{
                        $note .= "Met kans maatregel categorie: " . ( $opportunity->measureCategory ? $opportunity->measureCategory->name :'' ) . ".\n";
                    }
                }
            }
            if(!empty($intake->note)) {
                $note .= "Opmerkingen bewoner: " . ( $intake->note ) . ".\n\n";
            }

        }else{
            // Opmerking webformulier indien geen intake.
            $note = "Webformulier " . $webform->name . ".\n\n";
        }

        // Opmerkingen over eventuele ongeldige ibans toevoegen als notitie aan taak
        if($data['note']) $note .= $data['note'] . "\n\n";
        $note .= implode("\n", $this->taskErrors);

        $contactGroupId = null;
        if ($this->contactGroup) {
            $contactGroupId = $this->contactGroup->id;
            $note .= "Contact is aan groep " . $this->contactGroup->name . " gekoppeld.\n\n";
        }elseif($this->contactGroups && $this->contactGroups->count() == 1 ){
            $contactGroupId = $this->contactGroups[0]->id;
            $note .= "Contact is aan groep " . $this->contactGroups[0]->name . " gekoppeld.\n\n";
        }elseif($this->contactGroups && $this->contactGroups->count() > 1 )
            if ($this->contactGroups && $this->contactGroups->count() > 0) {
                $note .= "Contact is aan meerdere groepen gekoppeld.\n\n";
            }

        $taskTypeId = $data['type_id'];
        $taskType = TaskType::find($taskTypeId);
        if (!$taskType) {
            $taskTypeId = 6;
            $taskType = TaskType::find($taskTypeId);
            $this->log('Geen bekende waarde voor taak_type_id (' . $data['type_id'] . ') meegegeven, default naar ' . $taskTypeId . ' ' . $taskType->name . '.');
        }

        if($responsibleIds['responsible_user_id']) {
            $responsibleUserId = $responsibleIds['responsible_user_id'];
            $responsibleTeamId = null;
        }elseif($responsibleIds['responsible_team_id']) {
            $responsibleUserId = null;
            $responsibleTeamId = $responsibleIds['responsible_team_id'];
        }else{
            $responsibleUserId = $webform->responsible_user_id;
            $responsibleTeamId = $webform->responsible_team_id;
        }

        $this->log('Taak verantwoordelijke gebruiker : ' . $responsibleUserId);
        $this->log('Taak verantwoordelijke team : ' . $responsibleTeamId);

        $task = Task::create([
            'note' => $note,
            'type_id' => $taskTypeId,
            'contact_id' => $contact->id,
            'contact_group_id' => $contactGroupId,
            'finished' => $data['finished'] ? (bool)$data['finished'] : false,
            'date_planned_start' => (new Carbon())->startOfDay(),
            'date_planned_finish' => $datePlannedFinish,
            'campaign_id' => $data['campaign_id'] ? $data['campaign_id'] : null,
            'responsible_user_id' => $responsibleUserId,
            'responsible_team_id' => $responsibleTeamId,
            'intake_id' => $intake ? $intake->id : null,
            'opportunity_id' => $opportunityForTaskId,
            'housing_file_id' => $housingFile ? $housingFile->id : null,
            'project_id' => $participation ? $participation->project_id : null,
            'participation_project_id' => $participation ? $participation->id : null,
            'order_id' => $order ? $order->id : null,
        ]);

        if ($task->type && $task->type->uses_wf_new_task) {
            $taskWorkflowHelper = new TaskWorkflowHelper($task);
            $processed = $taskWorkflowHelper->processWorkflowEmailNewTask();
            if($processed)
            {
                $this->log('Nieuwe taak gemaild aan verantwoordelijke.');
                $task->date_sent_wf_new_task =  Carbon::now();
                $task->save();
            } else {
                $this->log('Nieuwe taak NIET gemaild aan verantwoordelijke.');
            }
        }

        if($task->finished){
            $task->date_finished = Carbon::today();
            $finished_by_user = User::find($responsibleIds['responsible_user_id'] ? $responsibleIds['responsible_user_id'] : $webform->responsible_user_id );
            $task->finished_by_id = $finished_by_user ? $finished_by_user->id : null;
            $task->save();
            $this->log('Taak met id ' . $task->id . ' automatisch gereed op ' . Carbon::parse($task->date_finished)->format('d-m-Y') . ' door verantwoordelijke: ' . ($finished_by_user?->fullname ?? 'geen verantwoordelijke gebruiker') );
        }

        $this->log('Taak met id ' . $task->id . ' aangemaakt.');

        foreach (TaskProperty::all() as $taskProperty) {
            if ($data[$taskProperty->code] != '') {
                TaskPropertyValue::create([
                    'property_id' => $taskProperty->id,
                    'task_id' => $task->id,
                    'value' => $data[$taskProperty->code],
                ]);
                $this->log('Eigenschap ' . $taskProperty->name . ' met waarde ' . $data[$taskProperty->code] . ' aan taak toegevoegd.');
            }
        }
    }

    protected function addTaskCheckContact(array $responsibleIds, Contact $contact, Webform $webform, $note)
    {
        $taskTypeId = 6;
        $taskType = TaskType::find($taskTypeId);
        $this->log('Taak Controle contact met taak_type_id (default) ' . $taskTypeId . ' ' . $taskType->name . ' aanmaken.');

        if($responsibleIds['responsible_user_id']) {
            $responsibleUserId = $responsibleIds['responsible_user_id'];
            $responsibleTeamId = null;
        }elseif($responsibleIds['responsible_team_id']) {
            $responsibleUserId = null;
            $responsibleTeamId = $responsibleIds['responsible_team_id'];
        }else{
            $responsibleUserId = $webform->responsible_user_id;
            $responsibleTeamId = $webform->responsible_team_id;
        }

        $task = Task::create([
            'note' => $note,
            'type_id' => $taskTypeId,
            'contact_id' => $contact->id,
            'contact_group_id' => null,
            'finished' => false,
            'date_planned_start' => (new Carbon())->startOfDay(),
            'date_planned_finish' => null,
            'responsible_user_id' => $responsibleUserId,
            'responsible_team_id' => $responsibleTeamId,
            'intake_id' => null,
            'project_id' => null,
            'participation_project_id' => null,
            'order_id' => null,
        ]);

        if ($task->type && $task->type->uses_wf_new_task) {
            $this->newTaskToEmail [] = $task->id;
            $this->processWorkflowEmailNewTask = true;
        }

        $this->log('Taak met id ' . $task->id . ' aangemaakt.');
    }

    protected function addOrderToContact(Contact $contact, array $data)
    {
        if (!$data['product_id']) {
            return null;
        }

        $guard = new WebformActionGuard();
        $guard->assertAllowed($this->webform, WebformActionCode::ORDER_CREATE, []);

        if ($data['product_id']) {
            $this->log('Er is een product meegegeven, order aanmaken.');

            $product = Product::find($data['product_id']);

            if (!$product) {
                $this->log('Product met id ' . $data['product_id'] . ' is niet gevonden, geen order aangemaakt.');
                $this->addTaskError('Ongeldige product code meegegeven bij verzenden webformulier.');
                return null;
            }

            $orderVariablePrice = null;
            if ($product->currentPrice && $product->currentPrice->has_variable_price) {
                if($data['variable_price']) {
                    $orderVariablePrice = $data['variable_price'];
                } else {
                    $this->log('Product met id ' . $data['product_id'] . ' is een product met variabele prijs maar variabele prijs is niet meegegeven, variabele prijs is op 0.00 gezet.');
                    $orderVariablePrice = 0.00;
                }
            } elseif($data['variable_price']) {
                $this->log('Product met id ' . $data['product_id'] . ' is een product zonder variabele prijs, meegegeven variabele prijs wordt niet gebruikt');
            }

            $statusId = $data['status_id'];
            if (!OrderStatus::exists($statusId)) {
                $this->log('Geen bekende waarde voor orderstatus meegegeven, default naar concept.');
                $statusId = 'concept';
            }

            $collectionFrequencyId = $data['collection_frequency_id'];
            if (!OrderCollectionFrequency::exists($collectionFrequencyId)) {
                $this->log('Geen bekende waarde voor order frequentie meegegeven, default naar once.');
                $collectionFrequencyId = 'once';
            }

            $paymentTypeId = $data['payment_type_id'];
            if (!OrderPaymentType::exists($paymentTypeId)) {
                $this->log('Geen bekende waarde voor betaalwijze meegegeven, default naar betaalwijze van product.');
                $paymentTypeId = $product->payment_type_id;
            }

            $dateNextInvoice = Carbon::make($data['date_next_invoice']);
            if (!$dateNextInvoice) {
                $this->log('Geen bekende volgende nota datum meegegeven voor order, default naar geen datum.');
                $dateNextInvoice = new Carbon();
            }

            $dateRequested = Carbon::make($data['date_requested']);
            if (!$dateRequested) {
                $this->log('Geen bekende aanvraag datum meegegeven voor order, default naar datum van vandaag.');
                $dateRequested = new Carbon();
            }

            $dateStart = Carbon::make($data['date_start']);
            if (!$dateStart) {
                $this->log('Geen bekende startdatum meegegeven voor orderproduct, default naar datum van vandaag.');
                $dateStart = new Carbon();
            }
            $datePeriodStartFirstInvoice = Carbon::make($data['date_period_start_first_invoice']);
            if (!$datePeriodStartFirstInvoice) {
                $this->log('Geen bekende notadatum start op meegegeven voor orderproduct, default naar datum van vandaag.');
                $datePeriodStartFirstInvoice = new Carbon();
            }

            $order = Order::create([
                'contact_id' => $contact->id,
                'administration_id' => $product->administration_id,
                'status_id' => $statusId,
                'subject' => ( isset($data['subject']) && !empty($data['subject']) ) ? $data['subject'] : $product->name,
                'payment_type_id' => $paymentTypeId,
                'email_template_id_transfer' => $product->administration ? $product->administration->email_template_id_transfer : null,
                'email_template_id_collection' => $product->administration ? $product->administration->email_template_id_collection : null,
                'email_template_reminder_id' => $product->administration ? $product->administration->email_template_reminder_id : null,
                'email_template_exhortation_id' => $product->administration ? $product->administration->email_template_exhortation_id : null,
                'date_requested' => $dateRequested,
                'date_next_invoice' => $dateNextInvoice,
                'collection_frequency_id' => $collectionFrequencyId,
                'invoice_text' => ( isset($data['invoice_text']) && !empty($data['invoice_text']) ) ? $data['invoice_text'] : null,
//                'IBAN' => '',
//                'iban_attn' => '',
            ]);

            $this->log('Order met id ' . $order->id . ' aangemaakt.');

            $amount = (int) $data['amount'];
            if($amount < 1) $amount = 1;
            $orderProduct = OrderProduct::create([
                'product_id' => $product->id,
                'order_id' => $order->id,
                'amount' => $amount,
                'date_start' => $dateStart,
                'variable_price' => $orderVariablePrice,
                'date_period_start_first_invoice' => $datePeriodStartFirstInvoice,
            ]);

            $this->log('Orderregel met id ' . $orderProduct->id . ' aangemaakt en gekoppeld aan order.');

            return $order;
        } else {
            $this->log('Er is geen product meegegeven, geen order aanmaken.');
            return null;
        }
    }

    /**
     * Valideer het verbindingstype voor een VvE-aanmelding.
     * Gebruik standaard 'vve_member' als geen verbindingstype is meegegeven.
     *
     * @param array $data
     * @return void
     */
    protected function validateOccupationForVve(array &$data): void
    {
        $occupationId = $data['contact']['occupation_id'];

        if ($occupationId === '') {
            $occupation = Occupation::where('code_ref', 'vve_member')->first();

            if (!$occupation) {
                $this->error(
                    'Geen verbindingstype meegegeven en standaardverbindingstype "vve_member" niet gevonden.',
                    422
                );
            }

            $data['contact']['occupation_id'] = $occupation->id;

            $this->log(
                'Geen verbindingstype meegegeven, standaard VvE lid gebruikt (' .
                $occupation->id . ').'
            );
        } else {
            $occupation = Occupation::find($occupationId);

            if (!$occupation) {
                $this->error(
                    'Ongeldig verbindingstype meegegeven (' . $occupationId . ').',
                    422
                );
            }

            $this->log(
                'Verbindingstype ingesteld op: ' .
                $occupation->primary_occupation . ' (' . $occupation->id . ').'
            );
        }
    }

    private function validateApiTypeForExternalWebform(Webform $webform): void
    {
        if ($webform->api_type === WebformApiType::HOOMDOSSIER_API) {
            $this->log('Webform met id ' . $webform->id . ' hoort bij Hoomdossier API en mag niet gebruikt worden voor Webform API.');
            $this->error('Webform not found', 404);
        }

        if ($webform->api_type === null) {
            $webform->api_type = WebformApiType::WEBFORM_API;
            $webform->save();

            $this->initializeActionsForLegacyWebform($webform);

            $this->log('Api type bij webform met id ' . $webform->id . ' automatisch ingesteld op webform_api.');
        }
    }

    private function initializeActionsForLegacyWebform(Webform $webform): void
    {
        $allowedParticipationStatusIds = ParticipantMutationStatus::query()
            ->orderBy('id')
            ->pluck('id')
            ->toArray();

        $participationAction = $webform->actions()->firstOrCreate(
            [
                'action_code' => WebformActionCode::PARTICIPATION_CREATE,
            ],
            [
                'enabled' => true,
            ]
        );

        $participationAction->filters()->updateOrCreate(
            [
                'field' => 'status_id',
                'operator' => 'in',
            ],
            [
                'value' => json_encode($allowedParticipationStatusIds),
            ]
        );

        $webform->actions()->firstOrCreate(
            [
                'action_code' => WebformActionCode::ORDER_CREATE,
            ],
            [
                'enabled' => true,
            ]
        );
    }

    protected function checkMaxRequests($webform)
    {
        $lastRequests = $webform->last_requests;

        // Eerst oude requests opschonen
        // Timestamp van een minuut geleden. Timestamps ouder dan deze worden eruit gegooid.
        $expireTimestamp = (new Carbon())->subMinute()->timestamp;
        $lastRequests = array_filter($lastRequests, function ($value) use ($expireTimestamp) {
            return $value > $expireTimestamp;
        });
        // Huidige request toevoegen, en opslaan.
        $lastRequests[] = (new Carbon())->timestamp;
        $webform->last_requests = array_values($lastRequests);
        $webform->save();

        // Checken of het max aantal is overschreden.
        if (count($lastRequests) > $webform->max_requests_per_minute) {
            $this->error('Maximum aantal aanroepen per minuut is bereikt.');
        }
    }

    /**
     * Check een ibannummer en schrijf hier evt logregels voor weg.
     *
     * @param string $iban Ibannummer
     * @param string $errorSubject Onderwerp waarvoor iban wordt gebruikt, voor in weergave foutmelding.
     * @return string
     */
    protected function checkIban(string $iban, string $errorSubject)
    {
        if ($iban == '') {
            $error = 'Geen iban meegegeven voor ' . $errorSubject;
            $this->log($error);
            return '';
        }
        $iban = preg_replace('/[^a-z0-9]+/i', '', trim(strtoupper($iban)));
        $newIban = new IBAN($iban);
        if (!$newIban->validate()) {
            $error = 'Ongeldige Iban ingelezen voor ' . $errorSubject;
            $this->log($error);
            $this->addTaskError($error);
        }

        return $iban;
    }

    protected function mailLog(array $data, bool $success, Webform $webform = null)
    {
        try {
            if (!$webform) {
                $this->log('Geen webform gevonden, verantwoordelijken kunnen daarom niet worden gemaild.');
                return;
            }

            $users = (new User())->newCollection();

            if($webform->mail_error_report == 1) {
                if ($webform->email_address_error_report == "") {
                    if ($webform->responsibleUser) {
                        $users->push($webform->responsibleUser);
                    } elseif ($webform->responsibleTeam && $webform->responsibleTeam->users()->exists()) {
                        $users = $webform->responsibleTeam->users;
                    }
                } else {
                    $dummyUser = new User();
                    $dummyUser->email = $webform->email_address_error_report;

                    $users->push($dummyUser);
                }

                Notification::send($users, new WebformRequestProcessed($this->logs, $data, $success, $webform));
            }
        } catch (\Exception $e) {
            report($e);
            $this->log('Fout bij mailen naar verantwoordelijken, fout is gerapporteerd.');
            return;
        }

        $this->log('Log is gemaild naar ' . $users->count() . ' verantwoordelijke(n).');
    }

    protected function logInfo()
    {
        // Extra regels toevoegen voor leesbaarheid log
        $logs = $this->logs;
        array_unshift($logs, "=====================================================");
        $logs[] = "\n";
        Log::info(implode("\n", $logs));
        $this->log('Log is gelogd naar het applicatielog.');
    }

    protected function addTaskError(string $error)
    {
        $this->taskErrors[] = $error;
    }

    private function doCreateHoomDossier()
    {
        $cooperation = Cooperation::first();
        $this->log("Aanmaken hoomdossier contact");
        if (!$cooperation || empty($cooperation->hoom_link)) {
            return $this->log("Kan geen Hoomdossier aanmaken want er is bij cooperatie geen hoomdossier link gevonden.");
        }
        if (!$this->contact) {
            return $this->log("Kan geen Hoomdossier aanmaken want er is geen contact gevonden.");
        }
        if ($this->contact->hoom_account_id) {
            return $this->log("Koppeling hoomdossier bestaat al.");
        } else {
            // aanmaken hoomdossier
            try {
                $contactController = new ContactController();
                $contactController->makeHoomdossier($this->contact);

                $note = "Webformulier " . $this->webform->name . ".\n\n";
                $note .= "Hoomdossier aangemaakt voor contact " . $this->contact->full_name . " (" . $this->contact->number . ").\n";
                $this->addTaskCheckContact($this->responsibleIds, $this->contact, $this->webform, $note);

            } catch (\Exception $errorHoomDossier) {
                $this->log("Fout bij aanmaken hoomdossier contact");

                $note = "Webformulier " . $this->webform->name . ".\n\n";
                $note .= "Fout bij aanmaken hoomdossier voor contact " . $this->contact->full_name . " (" . $this->contact->number . ").\n";
                $note .= "Controleer contactgegevens\n";
                $this->addTaskCheckContact($this->responsibleIds, $this->contact, $this->webform, $note);
            }
        }
    }

    /**
     * Status van laatste offerteverzoek van type "Bezoek" kunnen bijwerken.
     */
    private function updateLatestQuotationRequestVisitStatus($data)
    {
        if(!$data['status_id']){
            return;
        }

        $latestQuotationRequestVisit = QuotationRequest::whereHas('opportunityAction', function ($query) {
            $query->where('code_ref', 'visit');
        })->whereHas('opportunity.intake', function ($query) {
            $query->where('contact_id', $this->contact->id);
        })->when($data['coach_id'], function ($query) use ($data) {
            $query->where('contact_id', $data['coach_id']);
        })->when($data['campaign_id'], function ($query) use ($data) {
            $query->whereHas('opportunity.intake', function ($query) use ($data) {
                $query->where('campaign_id', $data['campaign_id']);
            });
        })->orderBy('created_at', 'desc')
            ->first();

        if (!$latestQuotationRequestVisit) {
            $this->log('Geen kansactie bezoek gevonden voor contact, coach en campagne, status kan niet worden bijgewerkt.');
            return;
        }

        $oldStatus = $latestQuotationRequestVisit->status;

        switch ($data['status_id']) {
            case 1:
                $latestQuotationRequestVisit->status_id = 7; // Geen afspraak gemaakt
                break;
            case 2:
                $latestQuotationRequestVisit->status_id = 8; // Afspraak gemaakt
                break;
            case 3:
                $latestQuotationRequestVisit->status_id = 9; // Afspraak uitgevoerd
                break;
            case 4:
                $latestQuotationRequestVisit->status_id = 14; // Afspraak afgezegd
                break;
            default:
                break;
        }

        $latestQuotationRequestVisit->save();

        $this->log('Kansactie bezoek gevonden voor contact, coach en campagne. Status bijgewerkt van ' . $oldStatus->name . ' naar ' . $latestQuotationRequestVisit->status()->first()->name);
    }

    /**
     * @param mixed $value
     * @param $contact_id
     * @return int|mixed
     */
    private function decryptValue(mixed $value, $fieldName): mixed
    {
        $decryptedValue = $value;
        try {
            if($value) {
                $decryptedValue = Crypt::decrypt($value);
            }
        } catch (DecryptException $e) {
            $this->log('Veld ' . $fieldName . ' bevat geen correcte waarde');
//            $decryptedValue = $value;
            $decryptedValue = '';
        }

        return $decryptedValue;
    }

    /**
     * @param array $dataQuotationRequest
     * @param $opportunity
     * @param Webform $webform
     * @return void
     * @throws WebformException
     */
    private function addQuotationRequestToOpportunity(array $dataQuotationRequest, $opportunity, Webform $webform): void
    {
        if(!$dataQuotationRequest['opportunity_action_type_code_ref']){
            $this->log("Geen kansactie_aanmaken meegegeven.");
        } else {

            // geen coach of organisatie
            $coachOrOrganisation = $this->getCoachOrOrganisation($dataQuotationRequest['coach_or_organisation_id'], $opportunity);

            $opportunityAction = OpportunityAction::where('code_ref', $dataQuotationRequest['opportunity_action_type_code_ref'])->first();
            if (!$opportunityAction) $this->error('Er is een ongeldige waarde voor kansactie_aanmaken (' . $dataQuotationRequest['opportunity_action_type_code_ref'] . ') meegegeven.');

            $quotationRequestStatus = QuotationRequestStatus::where('code_ref', $dataQuotationRequest['status_code_ref'])->where('opportunity_action_id', $opportunityAction->id)->first();
            if (!$quotationRequestStatus) {
                $quotationRequestStatus = QuotationRequestStatus::where('code_ref', 'default')->where('opportunity_action_id', $opportunityAction->id)->first();
                $this->log('Er is geen bekende waarde voor kansactie_aanmaken status meegegeven bij kansactie_type ' . $opportunityAction->name . ', default naar: ' . $quotationRequestStatus->name);
            }

            // Voor aanmaak van Intake, Opportunity en/of QuotationRequest worden created by and updated by via observers altijd bepaald obv Auth::id
            // Die moeten we eerst even setten als we dus hier vanuit webform komen.
            $this->setAuthUserForObservers($webform);

            // Default dates, amounts and notes to null
            $datePlannedAttempt1 = null;          // visit                                      / redirection
            $datePlannedAttempt2 = null;          // visit                                      / redirection
            $datePlannedAttempt3 = null;          // visit                                      / redirection
            $datePlanned = null;                  // visit / quotation-request / susidy-request
            $dateRecorded = null;                 // visit / quotation-request / susidy-request
            $dateReleased = null;                 //         quotation-request / susidy-request
            $dateApprovedClient = null;           //         quotation-request / susidy-request
            $dateApprovedProjectManager = null;   //         quotation-request / susidy-request
            $dateApprovedExternal = null;         //                             susidy-request
            $dateUnderReview = null;              //                             susidy-request
            $dateExecuted = null;                 //         quotation-request / susidy-request / redirection
            $dateUnderReviewDetermination = null; //                             susidy-request
            $dateApprovedDetermination = null;    //                             susidy-request

            $quotationAmount =  0;                //         quotation-request / susidy-request
            $costAdjustment = 0;                  //                             susidy-request
            $awardAmount = 0;                     //                             susidy-request
            $amountDetermination = 0;             //                             susidy-request

            $coachOrOrganisationNote = null;      // visit / quotation-request / susidy-request
            $projectmanagerNote = null;           //         quotation-request / susidy-request
            $externalpartyNote = null;            //         quotation-request / susidy-request / redirection
            $clientNote = null;                   //         quotation-request / susidy-request

            switch ($opportunityAction->code_ref) {
                case 'visit':
                    $datePlannedAttempt1 = $dataQuotationRequest['date_planned_attempt1'] ? Carbon::make($dataQuotationRequest['date_planned_attempt1']) : null;
                    $datePlannedAttempt2 = $dataQuotationRequest['date_planned_attempt2'] ? Carbon::make($dataQuotationRequest['date_planned_attempt2']) : null;
                    $datePlannedAttempt3 = $dataQuotationRequest['date_planned_attempt3'] ? Carbon::make($dataQuotationRequest['date_planned_attempt3']) : null;
                    $datePlanned = $dataQuotationRequest['date_planned'] ? Carbon::make($dataQuotationRequest['date_planned']) : null;
                    $dateRecorded = $dataQuotationRequest['date_recorded'] ? Carbon::make($dataQuotationRequest['date_recorded']) : null;

                    $coachOrOrganisationNote = $dataQuotationRequest['coach_or_organisation_note'] ?: null;
                    break;
                case 'quotation-request':
                    $datePlanned = $dataQuotationRequest['date_planned'] ? Carbon::make($dataQuotationRequest['date_planned']) : null;
                    $dateRecorded = $dataQuotationRequest['date_recorded'] ? Carbon::make($dataQuotationRequest['date_recorded']) : null;
                    $dateReleased = $dataQuotationRequest['date_released'] ? Carbon::make($dataQuotationRequest['date_released']) : null;
                    $dateApprovedClient = $dataQuotationRequest['date_approved_client'] ? Carbon::make($dataQuotationRequest['date_approved_client']) : null;
                    $dateApprovedProjectManager = $dataQuotationRequest['date_approved_project_manager'] ? Carbon::make($dataQuotationRequest['date_approved_project_manager']) : null;
                    $dateExecuted = $dataQuotationRequest['date_executed'] ? Carbon::make($dataQuotationRequest['date_executed']) : null;

                    $quotationAmount = $dataQuotationRequest['quotation_amount'] ?: null;;

                    $coachOrOrganisationNote = $dataQuotationRequest['coach_or_organisation_note'] ?: null;
                    $projectmanagerNote = $dataQuotationRequest['projectmanager_note'] ?: null;
                    $externalpartyNote = $dataQuotationRequest['externalparty_note'] ?: null;
                    $clientNote = $dataQuotationRequest['client_note'] ?: null;
                    break;
                case 'subsidy-request':
                    $datePlanned = $dataQuotationRequest['date_planned'] ? Carbon::make($dataQuotationRequest['date_planned']) : null;
                    $dateRecorded = $dataQuotationRequest['date_recorded'] ? Carbon::make($dataQuotationRequest['date_recorded']) : null;
                    $dateReleased = $dataQuotationRequest['date_released'] ? Carbon::make($dataQuotationRequest['date_released']) : null;
                    $dateApprovedClient = $dataQuotationRequest['date_approved_client'] ? Carbon::make($dataQuotationRequest['date_approved_client']) : null;
                    $dateApprovedProjectManager = $dataQuotationRequest['date_approved_project_manager'] ? Carbon::make($dataQuotationRequest['date_approved_project_manager']) : null;
                    $dateApprovedExternal = $dataQuotationRequest['date_approved_external'] ? Carbon::make($dataQuotationRequest['date_approved_external']) : null;
                    $dateUnderReview = $dataQuotationRequest['date_under_review'] ? Carbon::make($dataQuotationRequest['date_under_review']) : null;
                    $dateExecuted = $dataQuotationRequest['date_executed'] ? Carbon::make($dataQuotationRequest['date_executed']) : null;
                    $dateUnderReviewDetermination = $dataQuotationRequest['date_under_review_determination'] ? Carbon::make($dataQuotationRequest['date_under_review_determination']) : null;
                    $dateApprovedDetermination = $dataQuotationRequest['date_approved_determination'] ? Carbon::make($dataQuotationRequest['date_approved_determination']) : null;

                    $quotationAmount = $dataQuotationRequest['quotation_amount'] ?: 0;
                    $costAdjustment = $dataQuotationRequest['cost_adjustment'] ?: 0;
                    $awardAmount = $dataQuotationRequest['award_amount'] ?: 0;
                    $amountDetermination = $dataQuotationRequest['amount_determination'] ?: 0;

                    $coachOrOrganisationNote = $dataQuotationRequest['coach_or_organisation_note'] ?: null;
                    $projectmanagerNote = $dataQuotationRequest['projectmanager_note'] ?: null;
                    $externalpartyNote = $dataQuotationRequest['externalparty_note'] ?: null;
                    $clientNote = $dataQuotationRequest['client_note'] ?: null;
                    break;
                case 'redirection':
                    $datePlannedAttempt1 = $dataQuotationRequest['date_planned_attempt1'] ? Carbon::make($dataQuotationRequest['date_planned_attempt1']) : null;
                    $datePlannedAttempt2 = $dataQuotationRequest['date_planned_attempt2'] ? Carbon::make($dataQuotationRequest['date_planned_attempt2']) : null;
                    $datePlannedAttempt3 = $dataQuotationRequest['date_planned_attempt3'] ? Carbon::make($dataQuotationRequest['date_planned_attempt3']) : null;
                    $dateExecuted = $dataQuotationRequest['date_executed'] ? Carbon::make($dataQuotationRequest['date_executed']) : null;

                    $externalpartyNote = $dataQuotationRequest['externalparty_note'] ?: null;
                    break;
            }

            // indien opportunity_action_type_code_ref = 'visit', opportunity_action_district_id en coach_or_organisation_id gevuld zijn.
            // bepaal duration minutes
            $usesPlanning = false;
            $districtId = null;
            $durationMinutes = null;
            if (mb_strtolower((string)$dataQuotationRequest['opportunity_action_type_code_ref']) === 'visit' &&
                is_numeric($dataQuotationRequest['opportunity_action_district_id']) &&
                $coachOrOrganisation) {
                $districtId = $dataQuotationRequest['opportunity_action_district_id'] ?? null;
                $durationMinutes = $this->durationMinutesToUse($dataQuotationRequest['opportunity_action_district_id'], $dataQuotationRequest['duration_minutes']) ?? null;
                $usesPlanning = $durationMinutes !== null;
//                $this->log('Result durationMinutes ' . $durationMinutes);
            }

            $quotationRequest = QuotationRequest::create([
                'contact_id' => $coachOrOrganisation ? $coachOrOrganisation->id : null,
                'opportunity_id' => $opportunity->id,
                'opportunity_action_id' => $opportunityAction->id,
                'status_id' => $quotationRequestStatus->id,
                'quotation_text' => $dataQuotationRequest['quotation_text'],
                'date_planned_attempt1' => $datePlannedAttempt1,
                'date_planned_attempt2' => $datePlannedAttempt2,
                'date_planned_attempt3' => $datePlannedAttempt3,
                'date_planned' => $datePlanned,
                'date_recorded' => $dateRecorded,
                'date_released' => $dateReleased,
                'date_approved_client' => $dateApprovedClient,
                'date_approved_project_manager' => $dateApprovedProjectManager,
                'date_approved_external' => $dateApprovedExternal,
                'date_under_review' => $dateUnderReview,
                'date_executed' => $dateExecuted,
                'date_under_review_determination' => $dateUnderReviewDetermination,
                'date_approved_determination' => $dateApprovedDetermination,

                'quotation_amount' => $quotationAmount,
                'cost_adjustment' => $costAdjustment,
                'award_amount' => $awardAmount,
                'amount_determination' => $amountDetermination,
                'coach_or_organisation_note' => $coachOrOrganisationNote,
                'projectmanager_note' => $projectmanagerNote,
                'externalparty_note' => $externalpartyNote,
                'client_note' => $clientNote,
                'uses_planning' => $usesPlanning,
                'district_id' => $districtId,
                'duration_minutes' => $durationMinutes,
            ]);

            // Indien kansactie bijlage url meegegeven deze als document opslaan
            if($dataQuotationRequest['quotation_request_attachment']){
                $this->addAttachment(
                    description: 'Kansactie bijlage',
                    documentCreatedFromCodeRef: 'quotationrequest',
                    contactId: $quotationRequest->opportunity->intake->contact_id,
                    opportunityId: $quotationRequest->opportunity_id,
                    intakeId: $quotationRequest->opportunity->intake->id,
                    campaignId: $quotationRequest->opportunity->intake->campaign_id,
                    quotationRequestId: $quotationRequest->id,
                    attachmentUrl: $dataQuotationRequest['quotation_request_attachment']
                );
            }
            if($dataQuotationRequest['quotation_request_attachment_2']){
                $this->addAttachment(
                    description: 'Kansactie bijlage',
                    documentCreatedFromCodeRef: 'quotationrequest',
                    contactId: $quotationRequest->opportunity->intake->contact_id,
                    opportunityId: $quotationRequest->opportunity_id,
                    intakeId: $quotationRequest->opportunity->intake->id,
                    campaignId: $quotationRequest->opportunity->intake->campaign_id,
                    quotationRequestId: $quotationRequest->id,
                    attachmentUrl: $dataQuotationRequest['quotation_request_attachment_2']
                );
            }
            if($dataQuotationRequest['quotation_request_attachment_3']){
                $this->addAttachment(
                    description: 'Kansactie bijlage',
                    documentCreatedFromCodeRef: 'quotationrequest',
                    contactId: $quotationRequest->opportunity->intake->contact_id,
                    opportunityId: $quotationRequest->opportunity_id,
                    intakeId: $quotationRequest->opportunity->intake->id,
                    campaignId: $quotationRequest->opportunity->intake->campaign_id,
                    quotationRequestId: $quotationRequest->id,
                    attachmentUrl: $dataQuotationRequest['quotation_request_attachment_3']
                );
            }

            $this->log("Kansactie " . $opportunityAction->name . " met id " . $quotationRequest->id . " aangemaakt voor kans '" . $opportunity->number . "' en coach/organisatie '" . ($coachOrOrganisation ? $coachOrOrganisation->full_name : 'geen') . "'.");

        }
    }

    /**
     * Bepaalt de te gebruiken duur in minuten volgens de gestelde regels.
     *
     * @param int $districtId
     * @param string|int|null $durationMinutes bijv. 15 (mag leeg)
     *
     * @return int|null  Alleen: null, 30, 60, 90, ..., 300
     */
    private function durationMinutesToUse(int $districtId, string|int|null $durationMinutes): ?int
    {
        // opportunity_action_district_id moet een bestaand district zijn
        $district = District::find($districtId);
        if(!$district){
            $this->log("Onbekend kalender id meegegeven.");
            return null;
        }
        // indien $durationMinutes niet geldig, dan zetten op we hem op default duration minutes van district
        if (
            $durationMinutes === null ||
            $durationMinutes === '' ||
            false === filter_var($durationMinutes, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 300]])
        ) {
            if(!$district->default_duration_minutes){
                $this->log("Kansactie afspraak duratie is niet geldig. Moet een getal (aantal minuten) zijn tussen de 1 en 300. Er is ook geen default duratie bij afspraakkalender aanwezig, daarom niet opgenomen in planning.");
                return null;
            } else {
                $this->log("Kansactie afspraak duratie is niet geldig. Moet een getal (aantal minuten) zijn tussen de 1 en 300. Duratie met default gezet: " . $district->default_duration_minutes . " minuten");
                return $district->default_duration_minutes;
            }
        }

        // Afronden naar boven op halve uren (30-min stappen)
        //    0..30 => 30, 31..60 => 60, etc. max 300
        $durationMinutes = (int)$durationMinutes;
        $durationRoundedOn30minutes = (int)ceil($durationMinutes / 30) * 30;
        if ($durationRoundedOn30minutes > 300) {
            // Als rawMinutes binnen marge is, kan hier alleen gebeuren als rawMinutes=0 (nee) of 1..300 (ceil kan 300 max)
            // Maar voor de zekerheid:
            $durationRoundedOn30minutes = 300;
        }

        return $durationRoundedOn30minutes;
    }

    /**
     * @param array $dataQuotationRequest
     * @param $opportunity
     * @param Webform $webform
     * @return void
     * @throws WebformException
     */
    private function updateQuotationRequest(array $dataQuotationRequest, array $dataOpportunity, Webform $webform): void
    {

        if ($dataQuotationRequest['quotation_request_id']) {

            $fetchQuotationRequest = QuotationRequest::where('id', $dataQuotationRequest['quotation_request_id']);
            if (!$fetchQuotationRequest->exists()) {
                $this->error('Geen kansactie gevonden voor kansactie id (' . $dataQuotationRequest['quotation_request_id'] . ').');
                return;
            } elseif ($fetchQuotationRequest->count() > 1) {
                $this->error("Meerdere kansacties gevonden met id " . $dataQuotationRequest['quotation_request_id'] . " gevonden.");
                return;
            } else {
                $quotationRequest = $fetchQuotationRequest->first();
                $this->log("Kansactie met id " . $quotationRequest->id .  " gevonden.");
            }

        } else {
            $this->log('Er is geen kansactie_id meegegeven, kansactie bij kans niet bijwerken.');
            return;
        }

        // Voor aanmaak van Intake, Opportunity en/of QuotationRequest worden created by and updated by via observers altijd bepaald obv Auth::id
        // Die moeten we eerst even setten als we dus hier vanuit webform komen.
        $this->setAuthUserForObservers($webform);

        // Als kans_code is meegegeven, dan werken we die bij
        if ($dataOpportunity['opportunity_code']) {
            if($quotationRequest->opportunity){
                $quotationRequest->opportunity->opportunity_code = $dataOpportunity['opportunity_code'];
                $quotationRequest->opportunity->save();
                $this->log('Kans code ' . $dataOpportunity['opportunity_code'] . ' bijgewerkt bij kans ' . $quotationRequest->opportunity->number . ' (' . $quotationRequest->opportunity->id. ').');

            } else {
                $this->log('Geen kans gevonden bij kansactie id (' . $dataQuotationRequest['quotation_request_id'] . '). Kans code ' . $dataOpportunity['opportunity_code'] . ' wordt niet bijgewerkt.');
            }
        }

        $coachOrOrganisation = null;
        if($dataQuotationRequest['coach_or_organisation_id']) {
            $coachOrOrganisation = $this->getCoachOrOrganisation($dataQuotationRequest['coach_or_organisation_id'], $quotationRequest->opportunity);
            if ($coachOrOrganisation !== null) {
                $quotationRequest->contact_id = $coachOrOrganisation->id;
            }
        }
        // When quotation_text filled in
        if($dataQuotationRequest['quotation_text']) {
            $quotationRequest->quotation_text = $dataQuotationRequest['quotation_text'];
        }

        if($dataQuotationRequest['status_code_ref']) {
            $quotationRequestStatus = QuotationRequestStatus::where('code_ref', $dataQuotationRequest['status_code_ref'])->where('opportunity_action_id', $quotationRequest->opportunity_action_id)->first();
            if ($quotationRequestStatus) {
                $quotationRequest->status_id =  $quotationRequestStatus->id;
            } else {
                $this->log("Ongeldig kansactie_status code ref meegegeven: ". $dataQuotationRequest['status_code_ref'] . "'.");
            }
        }

        if ($dataQuotationRequest['date_planned_attempt1']) {
            $quotationRequest->date_planned_attempt1 = Carbon::make($dataQuotationRequest['date_planned_attempt1']);;
        }
        if ($dataQuotationRequest['date_planned_attempt2']) {
            $quotationRequest->date_planned_attempt2 = Carbon::make($dataQuotationRequest['date_planned_attempt2']);;
        }
        if ($dataQuotationRequest['date_planned_attempt3']) {
            $quotationRequest->date_planned_attempt1 = Carbon::make($dataQuotationRequest['date_planned_attempt3']);;
        }
        if ($dataQuotationRequest['date_planned']) {
            $quotationRequest->date_planned = Carbon::make($dataQuotationRequest['date_planned']);;
        }
        if ($dataQuotationRequest['date_recorded']) {
            $quotationRequest->date_recorded = Carbon::make($dataQuotationRequest['date_recorded']);;
        }
        if ($dataQuotationRequest['date_released']) {
            $quotationRequest->date_released = Carbon::make($dataQuotationRequest['date_released']);;
        }
        if ($dataQuotationRequest['date_approved_client']) {
            $quotationRequest->date_approved_client = Carbon::make($dataQuotationRequest['date_approved_client']);;
        }
        if ($dataQuotationRequest['date_approved_project_manager']) {
            $quotationRequest->date_approved_project_manager = Carbon::make($dataQuotationRequest['date_approved_project_manager']);;
        }
        if ($dataQuotationRequest['date_approved_external']) {
            $quotationRequest->date_approved_external = Carbon::make($dataQuotationRequest['date_approved_external']);;
        }
        if ($dataQuotationRequest['date_under_review']) {
            $quotationRequest->date_under_review = Carbon::make($dataQuotationRequest['date_under_review']);;
        }
        if ($dataQuotationRequest['date_executed']) {
            $quotationRequest->date_executed = Carbon::make($dataQuotationRequest['date_executed']);;
        }
        if ($dataQuotationRequest['date_under_review_determination']) {
            $quotationRequest->date_under_review_determination = Carbon::make($dataQuotationRequest['date_under_review_determination']);;
        }
        if ($dataQuotationRequest['date_approved_determination']) {
            $quotationRequest->date_approved_determination = Carbon::make($dataQuotationRequest['date_approved_determination']);;
        }

        if ($dataQuotationRequest['quotation_amount']) {
            $quotationRequest->quotation_amount = $dataQuotationRequest['quotation_amount'];
        }
        if ($dataQuotationRequest['cost_adjustment']) {
            $quotationRequest->cost_adjustment = $dataQuotationRequest['cost_adjustment'];
        }
        if ($dataQuotationRequest['award_amount']) {
            $quotationRequest->award_amount = $dataQuotationRequest['award_amount'];
        }
        if ($dataQuotationRequest['amount_determination']) {
            $quotationRequest->amount_determination = $dataQuotationRequest['amount_determination'];
        }

        if ($dataQuotationRequest['coach_or_organisation_note']) {
            $quotationRequest->coach_or_organisation_note = $dataQuotationRequest['coach_or_organisation_note'];
        }
        if ($dataQuotationRequest['projectmanager_note']) {
            $quotationRequest->projectmanager_note = $dataQuotationRequest['projectmanager_note'];
        }
        if ($dataQuotationRequest['externalparty_note']) {
            $quotationRequest->externalparty_note = $dataQuotationRequest['externalparty_note'];
        }
        if ($dataQuotationRequest['client_note']) {
            $quotationRequest->client_note = $dataQuotationRequest['client_note'];
        }

        $quotationRequest->save();

        // Indien kansactie bijlage url meegegeven deze als document opslaan
        if($dataQuotationRequest['quotation_request_attachment']){
            $this->addAttachment(
                description: 'Kansactie bijlage',
                documentCreatedFromCodeRef: 'quotationrequest',
                contactId: $quotationRequest->opportunity->intake->contact_id,
                opportunityId: $quotationRequest->opportunity_id,
                intakeId: $quotationRequest->opportunity->intake->id,
                campaignId: $quotationRequest->opportunity->intake->campaign_id,
                quotationRequestId: $quotationRequest->id,
                attachmentUrl: $dataQuotationRequest['quotation_request_attachment']
            );
        }
        if($dataQuotationRequest['quotation_request_attachment_2']){
            $this->addAttachment(
                description: 'Kansactie bijlage',
                documentCreatedFromCodeRef: 'quotationrequest',
                contactId: $quotationRequest->opportunity->intake->contact_id,
                opportunityId: $quotationRequest->opportunity_id,
                intakeId: $quotationRequest->opportunity->intake->id,
                campaignId: $quotationRequest->opportunity->intake->campaign_id,
                quotationRequestId: $quotationRequest->id,
                attachmentUrl: $dataQuotationRequest['quotation_request_attachment_2']
            );
        }
        if($dataQuotationRequest['quotation_request_attachment_3']){
            $this->addAttachment(
                description: 'Kansactie bijlage',
                documentCreatedFromCodeRef: 'quotationrequest',
                contactId: $quotationRequest->opportunity->intake->contact_id,
                opportunityId: $quotationRequest->opportunity_id,
                intakeId: $quotationRequest->opportunity->intake->id,
                campaignId: $quotationRequest->opportunity->intake->campaign_id,
                quotationRequestId: $quotationRequest->id,
                attachmentUrl: $dataQuotationRequest['quotation_request_attachment_3']
            );
        }

        $this->log("Kansactie " . $quotationRequest->opportunityAction->name . " met id " . $quotationRequest->id . " bijgewerkt bij kans: " . $quotationRequest->opportunity->number . ") en coach/organisatie '" . ($coachOrOrganisation ? $coachOrOrganisation->full_name : 'geen') . "'.");
    }

    protected function addAttachment($description, $documentCreatedFromCodeRef, $contactId, $opportunityId, $intakeId, $campaignId, $quotationRequestId, $attachmentUrl)
    {
        $allowedFileTypes = ['png', 'jpg', 'jpeg', 'pdf'];

        /*
         * Haal alleen het pad uit de URL.
         * Hierdoor hebben queryparameters geen invloed op de extensie
         * of de eventuele bestandsnaam.
         */
        $urlPath = parse_url($attachmentUrl, PHP_URL_PATH);

        if (!$urlPath) {
            $this->log($description . ' bevat geen geldige URL.');

            return;
        }

        $urlFileName = basename($urlPath);
        $fileType = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));

        /*
         * Bestaande functionaliteit:
         * URL bevat een toegestane bestandsextensie.
         */
        $isExistingAttachmentUrl = in_array(
            $fileType,
            $allowedFileTypes,
            true
        );

        /*
         * Nieuwe functionaliteit:
         * URL zonder bestandsextensie, maar wel een signed PDF-URL.
         *
         * Hiervoor moeten beide voorwaarden gelden:
         * - het URL-pad bevat /pdf/;
         * - de queryparameter signature bestaat en is niet leeg.
         */
        parse_str(
            parse_url($attachmentUrl, PHP_URL_QUERY) ?? '',
            $queryParameters
        );

        $isSignedPdfUrl =
            str_contains($urlPath, '/pdf/')
            && isset($queryParameters['signature'])
            && trim((string)$queryParameters['signature']) !== '';

        /*
         * Voorkom dat een willekeurige URL wordt opgehaald.
         */
        if (!$isExistingAttachmentUrl && !$isSignedPdfUrl) {
            $this->log(
                $description . '  URL heeft geen toegestaan formaat '
                . 'en is geen geldige signed PDF URL.'
            );

            return;
        }

        try {
            $response = Http::connectTimeout(10)
                ->timeout(30)
                ->get($attachmentUrl);

            if (!$response->successful()) {
                $this->log(
                    $description . '  kon niet worden opgehaald. '
                    . 'HTTP-status: ' . $response->status()
                );

                return;
            }

            if ($isExistingAttachmentUrl) {
                /*
                 * Bestaande URL met bestandsnaam:
                 * behoud de huidige bestandsnaam en extensie.
                 */
                $fileName = $urlFileName;
            } else {
                /*
                 * Signed PDF-URL zonder bestandsnaam.
                 *
                 * Controleer na het ophalen of het daadwerkelijk een PDF is.
                 */
                $contentType = strtolower(
                    trim(
                        explode(
                            ';',
                            $response->header('Content-Type', '')
                        )[0]
                    )
                );

                if ($contentType !== 'application/pdf') {
                    $this->log(
                        $description . '  via signed PDF URL is geen PDF. '
                        . 'Ontvangen Content-Type: '
                        . ($contentType ?: 'onbekend')
                    );

                    return;
                }

                $fileType = 'pdf';
                $contentDisposition = $response->header('Content-Disposition');

                $fileName = null;

                if ($contentDisposition) {
                    if (preg_match('/filename\*=UTF-8\'\'([^;]+)/i', $contentDisposition, $matches)) {
                        $fileName = rawurldecode(trim($matches[1]));
                    } elseif (preg_match('/filename="?([^";]+)"?/i', $contentDisposition, $matches)) {
                        $fileName = trim($matches[1]);
                    }
                }

                if ($fileName) {
                    $fileName = basename(
                        str_replace('\\', '/', trim($fileName, "\"' "))
                    );
                }

                if (!$fileName) {
                    $fileName = Str::slug($description) . '.pdf';
                }
            }

            $documentCreatedFrom = DocumentCreatedFrom::where(
                'code_ref',
                $documentCreatedFromCodeRef
            )->first();

            if (!$documentCreatedFrom) {
                $this->log(
                    $description . '  kon niet worden opgeslagen: '
                    . 'DocumentCreatedFrom met code_ref ' . $documentCreatedFromCodeRef . ' ontbreekt.'
                );

                return;
            }

            $document = new Document();
            $document->description = $description;
            $document->document_type = 'upload';
            $document->document_group = 'general';
            $document->filename = $fileName;

            $document->contact_id = $contactId;
            $document->opportunity_id = $opportunityId;
            $document->intake_id = $intakeId;
            $document->campaign_id = $campaignId;
            $document->quotation_request_id = $quotationRequestId;
            $document->document_created_from_id = $documentCreatedFrom->id;

            $document->save();

            /*
             * De fysieke bestandsnaam in Bigstorage blijft altijd uniek.
             */
            $uniqueName = Str::uuid() . '.' . $fileType;

            $filePathAndName = "{$document->document_group}/"
                . Carbon::parse($document->created_at)->year
                . "/{$uniqueName}";

            $stored = Storage::disk('documents')->put(
                $filePathAndName,
                $response->body()
            );

            if (!$stored) {
                /*
                 * Voorkom een Document-record zonder fysiek bestand.
                 */
                $document->delete();

                $this->log(
                    $description . '  ' . $fileName
                    . ' kon niet worden opgeslagen in Bigstorage.'
                );

                return;
            }

            $document->file_path_and_name = $filePathAndName;
            $document->save();

            $this->log(
                $description . '  ' . $fileName
                . ' opgeslagen als ' . $documentCreatedFrom->name
                . ' document in Bigstorage'
            );
        } catch (\Throwable $exception) {
            $this->log(
                'Fout bij ophalen of opslaan ' . $description . ': '
                . $exception->getMessage()
            );
        }
    }

    /**
     * @param $value
     * @param $decimalSeparator
     * @return null
     * @throws WebformException
     */
    private function sanitizeDecimals($value)
    {
        //If $decimalSeparator is a dot (.), then $thousandSeparator will be set to a comma (,) and the other way around
        $thousandSeparator = $this->decimalSeparator === '.' ? ',' : '.';

        // Remove thousand separators
        $value = str_replace($thousandSeparator, '', $value);

        // Replace decimal separator with dot for float conversion
        $value = str_replace($this->decimalSeparator, '.', $value);

        // Convert to float
        return floatval($value);
    }

    /**
     * @param $coach_or_organisation_id
     * @param $opportunity
     * @return null
     * @throws WebformException
     */
    private function getCoachOrOrganisation($coach_or_organisation_id, $opportunity)
    {
        // geen coach of organisatie
        $coachOrOrganisation = null;
        if (!$coach_or_organisation_id) {
            $this->log("Geen Coach of Organisatie meegegeven.");
            // wel coach of organisatie meegegeven, dan moet hij bestaan als betrokken coach of organisatie bij campagne (via kans->intake->campagne)
        } else {
            $coachOrOrganisation = Contact::find($coach_or_organisation_id);
            if (!$coachOrOrganisation) {
                $this->error('Meegegeven kansactie_org_of_coach (' . $coach_or_organisation_id . ') niet gevonden als contact.');
            } else {
                $this->log("Coach of Organisatie met id " . $coachOrOrganisation->id . " gevonden.");
            }
            //check of coach of organisatie gebruikt mag worden voor deze kans(actie)
            if ($coachOrOrganisation->isCoach()) {
                if (!$coachOrOrganisation->coachCampaigns()->wherePivot('campaign_id', $opportunity->intake->campaign_id)->exists()) {
                    $this->error('Meegegeven waarde voor kansactie_org_of_coach (' . $coach_or_organisation_id . ') is geen betrokken coach bij campagne ' . $opportunity->intake->campaign->name . ' (' . $opportunity->intake->campaign->id . ').');
                };
            } elseif ($coachOrOrganisation->isOrganisation()) {
                if (!$coachOrOrganisation->organisation->campaigns()->wherePivot('campaign_id', $opportunity->intake->campaign_id)->exists()) {
                    $this->error('Meegegeven waarde voor kansactie_org_of_coach (' . $coach_or_organisation_id . ') is geen betrokken organisatie bij campagne ' . $opportunity->intake->campaign->name . ' (' . $opportunity->intake->campaign->id . ').');
                };
            } else {
                $this->error('Meegegeven waarde voor kansactie_org_of_coach (' . $coach_or_organisation_id . ') is geen coach of organisatie.');
            }
        }
        return $coachOrOrganisation;
    }

    /**
     * @param Webform $webform
     * @return void
     */
    private function setAuthUserForObservers(Webform $webform): void
    {
        $responsibleUser = User::find($webform->responsible_user_id);
        if ($responsibleUser) {
            Auth::setUser($responsibleUser);
            $this->log('Kansactie verantwoordelijke gebruiker : ' . $webform->responsible_user_id);
        } else {
            $responsibleTeam = Team::find($webform->responsible_team_id);
            if ($responsibleTeam && $responsibleTeam->users) {
                $teamFirstUser = $responsibleTeam->users->first();
                Auth::setUser($teamFirstUser);
                $this->log('Kansactie verantwoordelijke gebruiker : ' . $teamFirstUser->id);
            } else {
                $this->log('Kansactie verantwoordelijke gebruiker : onbekend');
            }
        }
    }

}
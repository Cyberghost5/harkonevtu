<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppSetting;
use App\Models\ExamPinType;
use App\Models\OnboardingSlide;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class AdminSettingsController extends Controller
{
    // ── General Settings ─────────────────────────────────────────────────────

    public function general()
    {
        $keys = [
            'site_name','site_url','site_description','site_keywords',
            'location','copyright','admin_email',
            'favicon','logo1','logo2',
            'email_verification','otp_verification',
            'theme_color','app_version',
            'support_whatsapp','support_phone','support_email','support_hours','support_ticket_url',
            'agent_upgrade_fee','kyc_fee',
            'session_idle_timeout','landing_page_layout',
            'app_min_version','app_force_update','app_maintenance_mode','app_maintenance_message',
            'whatsapp_group_link','telegram_channel_link',
            'play_store_url','app_store_url','apk_download_url',
        ];
        $s = AppSetting::getMany($keys);
        return view('admin.settings.general', compact('s'));
    }

    public function updateGeneral(Request $request)
    {
        $textFields = [
            'site_name','site_url','site_description','site_keywords',
            'location','copyright','admin_email',
            'email_verification','otp_verification',
            'theme_color','app_version',
            'support_whatsapp','support_phone','support_email','support_hours','support_ticket_url',
            'agent_upgrade_fee','kyc_fee',
            'session_idle_timeout','landing_page_layout',
            'app_min_version','app_force_update','app_maintenance_mode','app_maintenance_message',
            'whatsapp_group_link','telegram_channel_link',
            'play_store_url','app_store_url','apk_download_url',
        ];

        foreach ($textFields as $key) {
            AppSetting::set($key, $request->input($key, ''));
        }

        foreach (['favicon', 'logo1', 'logo2'] as $field) {
            if ($request->hasFile($field) && $request->file($field)->isValid()) {
                // Delete old file
                $old = AppSetting::get($field);
                if ($old && Storage::disk('public')->exists($old)) {
                    Storage::disk('public')->delete($old);
                }
                $path = $request->file($field)->store('settings', 'public');
                AppSetting::set($field, $path);
            }
        }

        return back()->with('success', 'General settings saved successfully.');
    }

    // ── Email Settings ────────────────────────────────────────────────────────

    public function email()
    {
        $keys = ['mail_host','mail_username','mail_password','mail_port','mail_from_address','mail_reply_to'];
        $s = AppSetting::getMany($keys);
        return view('admin.settings.email', compact('s'));
    }

    public function updateEmail(Request $request)
    {
        $fields = ['mail_host','mail_username','mail_password','mail_port','mail_from_address','mail_reply_to'];
        foreach ($fields as $key) {
            AppSetting::set($key, $request->input($key, ''));
        }
        return back()->with('success', 'Email settings saved successfully.');
    }

    public function sendTestEmail(Request $request)
    {
        $to = AppSetting::get('admin_email') ?: auth()->user()->email;



        try {
            Mail::raw('This is a test email from ' . AppSetting::get('site_name', 'PayPulse') . '. Your email configuration is working correctly.', function ($msg) use ($to) {
                $msg->to($to)->subject('Test Email - ' . AppSetting::get('site_name', 'PayPulse'));
            });
            return back()->with('success', 'Test email sent to ' . $to);
        } catch (\Exception $e) {
            return back()->with('error', 'Failed to send test email: ' . $e->getMessage());
        }
    }

    // ── API Keys Settings ─────────────────────────────────────────────────────

    public function apiKeys()
    {
        $keys = [
            'flutterwave_public_key','flutterwave_secret_key','flutterwave_encryption_key','flutterwave_bvn','flutterwave_status',
            'paystack_public_key','paystack_secret_key','paystack_status',
            'monnify_api_key','monnify_secret_key','monnify_contract_no','monnify_mode','monnify_status',
            'payscribe_secret_key','payscribe_public_key','payscribe_status',
            'smeplug_private_key','smeplug_status',
            'tx_charge_m2m','tx_charge_m2m_type','tx_charge_bank','tx_charge_bank_type','active_gateway',
            'vtpass_username','vtpass_password','vtpass_api_key','vtpass_public_key','vtpass_secret_key','vtpass_base_url','vtpass_status',
            'primebiller_api_key','primebiller_status',
            'aabaxztech_username','aabaxztech_password','aabaxztech_api_key','aabaxztech_status',
            'autopilot_email','autopilot_api_key','autopilot_status',
            'easyaccess_api_key','easyaccess_status',
            'legitdataway_username','legitdataway_password','legitdataway_api_key','legitdataway_status',
            'merrybills_username','merrybills_password','merrybills_pin','merrybills_token','merrybills_status',
            'clubkonnect_user_id','clubkonnect_api_key','clubkonnect_status',
            'globacom_xapi_key','globacom_email','globacom_sponsor_id','globacom_bucket_id','globacom_status',
            'termii_api_key','termii_status',
            'bulksms_sender','bulksms_api_key','bulksms_amount_per_unit','bulksms_agent_rate','bulksms_gateway','bulksms_status',
            'onesignal_app_id','onesignal_api_key','onesignal_status',
            'qoreid_client_key','qoreid_secret_key','qoreid_mode','qoreid_status',
            'kyc_provider',
            'mtn_ers_username','mtn_ers_pin','mtn_ers_endpoint','mtn_ers_mode','mtn_ers_originator_msisdn','mtn_ers_status',
            'glo_ers_username','glo_ers_password','glo_ers_endpoint','glo_ers_mode','glo_ers_client_id','glo_ers_distributor_id','glo_ers_distributor_userid','glo_ers_status',
            'nine_mobile_evc_username','nine_mobile_evc_password','nine_mobile_evc_key','nine_mobile_evc_token','nine_mobile_evc_source_id','nine_mobile_evc_third_party_id','nine_mobile_evc_channel_id','nine_mobile_evc_endpoint','nine_mobile_evc_mode','nine_mobile_evc_status',
            'google_client_id','google_client_secret','google_redirect_uri','google_auth_status',
            'gemini_api_key','gemini_model','gemini_status',
            'airtime2cash_phone','airtime2cash_tx_charge','airtime2cash_max_per_payment','airtime2cash_min_per_payment',
            'airtime2cash_phone_mtn','airtime2cash_charge_mtn','airtime2cash_status_mtn',
            'airtime2cash_phone_airtel','airtime2cash_charge_airtel','airtime2cash_status_airtel',
            'airtime2cash_phone_glo','airtime2cash_charge_glo','airtime2cash_status_glo',
            'airtime2cash_phone_9mobile','airtime2cash_charge_9mobile','airtime2cash_status_9mobile',
            'referral_commission','referral_min_withdrawal','referral_min_total_spent',
        ];
        $s = AppSetting::getMany($keys);
        
        $statusKeys = [
            'flutterwave_status','paystack_status','monnify_status','payscribe_status','smeplug_status','vtpass_status',
            'primebiller_status','aabaxztech_status','autopilot_status','easyaccess_status','legitdataway_status',
            'merrybills_status','clubkonnect_status','globacom_status','termii_status','bulksms_status',
            'onesignal_status','qoreid_status','mtn_ers_status','glo_ers_status','nine_mobile_evc_status','google_auth_status','gemini_status',
            'airtime2cash_status_mtn','airtime2cash_status_airtel','airtime2cash_status_glo','airtime2cash_status_9mobile',
        ];
        foreach ($statusKeys as $stKey) {
            if (!isset($s[$stKey]) || $s[$stKey] === '') {
                $s[$stKey] = '1';
            }
        }

        return view('admin.settings.api-keys', compact('s'));
    }

    public function updateApiKeys(Request $request)
    {
        $passwordFields = ['vtpass_password','aabaxztech_password','legitdataway_password','merrybills_password', 'mtn_ers_pin', 'glo_ers_password', 'nine_mobile_evc_password', 'nine_mobile_evc_key', 'nine_mobile_evc_token', 'google_client_secret', 'gemini_api_key', 'payscribe_secret_key', 'smeplug_private_key'];
        $data = $request->except(['_token','_method']);
        foreach ($data as $key => $value) {
            if (in_array($key, $passwordFields) && ($value === null || $value === '')) {
                continue; // don't wipe existing passwords
            }
            if (is_string($value)) {
                $value = trim($value);
            }
            AppSetting::set($key, $value ?? '');
        }
        return back()->with('success', 'API keys saved successfully.');
    }

    // ── API Settings ──────────────────────────────────────────────────────────

    public function api()
    {
        $keys = [
            'data_api_mtn','data_api_airtel','data_api_glo','data_api_etisalat',
            'mtn_sme','mtn_gifting','mtn_sme2','mtn_awoof','mtn_corporate_gifting',
            'airtel_gifting','airtel_corporate_gifting','airtel_awoof',
            'glo_awoof','glo_corporate_gifting',
            'etisalat_sme','etisalat_gifting',
            'airtime_net_mtn','airtime_net_airtel','airtime_net_glo','airtime_net_etisalat',
            'airtime_api','datacard_api','airtime_pin_api',
            'airtime_pin_net_mtn','airtime_pin_net_airtel','airtime_pin_net_glo','airtime_pin_net_etisalat',
            'epins_api','electricity_api','cable_api','betting_api',
            'dealing_charge',
            'betting_charge','betting_min_amount',
            'airtime_daily_limit','data_daily_limit','electricity_daily_limit','cable_daily_limit','epins_daily_limit','betting_daily_limit',
            'airtime_off_percentage_mtn','airtime_off_percentage_airtel','airtime_off_percentage_glo','airtime_off_percentage_etisalat',
            'airtime_agent_off_percentage_mtn','airtime_agent_off_percentage_airtel','airtime_agent_off_percentage_glo','airtime_agent_off_percentage_etisalat',
            'normal_pin_mtn','normal_pin_airtel','normal_pin_glo','normal_pin_etisalat',
            'agent_pin_mtn','agent_pin_airtel','agent_pin_glo','agent_pin_etisalat',
            // service enable/disable toggles
            'service_data','service_airtime','service_electricity',
            'service_cable','service_epins','service_betting',
            'service_recharge_card_printing','service_airtime_to_cash',
            'service_bulksms',
            'service_funding_gateway','service_funding_auto_bank',
            'service_funding_manual','service_funding_coupon',
        ];
        $examPinTypes = ExamPinType::orderBy('id')->get();
        foreach ($examPinTypes as $examPinType) {
            $keys[] = 'epins_api_' . $examPinType->slug;
        }
        $s = AppSetting::getMany($keys);

        // Map and synchronize views settings variables from the database keys
        $mirrorMap = [
            'mtn_sme'                  => 'data_type_mtn_sme',
            'mtn_gifting'              => 'data_type_mtn_gifting',
            'mtn_awoof'                => 'data_type_mtn_awoof',
            'mtn_corporate_gifting'    => 'data_type_mtn_cg',
            'airtel_gifting'           => 'data_type_airtel_gifting',
            'airtel_corporate_gifting' => 'data_type_airtel_cg',
            'airtel_awoof'             => 'data_type_airtel_awoof',
            'glo_awoof'                => 'data_type_glo_awoof',
            'glo_corporate_gifting'    => 'data_type_glo_cg',
            'etisalat_sme'             => 'data_type_etisalat_sme',
            'etisalat_gifting'         => 'data_type_etisalat_gifting',
        ];

        foreach ($mirrorMap as $viewKey => $dbKey) {
            $dbVal = AppSetting::get($dbKey);
            if ($dbVal !== null) {
                $s[$viewKey] = ($dbVal === '1') ? 'Enable' : 'Disable';
            }
        }

        // Only surface providers whose credentials have been configured AND status is enabled
        $providerCredentialMap = [
            'vtpass'          => ['cred' => 'vtpass_api_key',      'status' => 'vtpass_status'],
            'easyaccess'      => ['cred' => 'easyaccess_api_key',  'status' => 'easyaccess_status'],
            'primebiller'     => ['cred' => 'primebiller_api_key', 'status' => 'primebiller_status'],
            'payscribe'       => ['cred' => 'payscribe_secret_key','status' => 'payscribe_status'],
            'merrybills'      => ['cred' => 'merrybills_token',    'status' => 'merrybills_status'],
            'clubkonnect'     => ['cred' => 'clubkonnect_api_key', 'status' => 'clubkonnect_status'],
            'autopilot'       => ['cred' => 'autopilot_api_key',   'status' => 'autopilot_status'],
            'aabaxztech'      => ['cred' => 'aabaxztech_api_key',  'status' => 'aabaxztech_status'],
            'legitdataway'    => ['cred' => 'legitdataway_api_key','status' => 'legitdataway_status'],
            'globacom'        => ['cred' => 'globacom_xapi_key',   'status' => 'globacom_status'],
            'smeplug'         => ['cred' => 'smeplug_private_key', 'status' => 'smeplug_status'],
            'mtn_ers'         => ['cred' => 'mtn_ers_username',    'status' => 'mtn_ers_status'],
            'glo_ers'         => ['cred' => 'glo_ers_username',    'status' => 'glo_ers_status'],
            'nine_mobile_evc' => ['cred' => 'nine_mobile_evc_username', 'status' => 'nine_mobile_evc_status'],
        ];

        $keysToFetch = [];
        foreach ($providerCredentialMap as $cfg) {
            $keysToFetch[] = $cfg['cred'];
            $keysToFetch[] = $cfg['status'];
        }
        $credValues = AppSetting::getMany($keysToFetch);

        $availableProviders = [];
        foreach ($providerCredentialMap as $name => $cfg) {
            $hasCred  = !empty($credValues[$cfg['cred']])
                || !empty(config("services.{$name}.secret_key"))
                || !empty(config("services.{$name}.api_key"))
                || !empty(config("services.{$name}.public_key"))
                || !empty(config("services.{$name}.private_key"))
                || !empty(config("services.{$name}.token"));
            $isEnabled = ($credValues[$cfg['status']] ?? '1') !== '0';
            if ($hasCred && $isEnabled) {
                $availableProviders[] = $name;
            }
        }

        // Per-service integrated API lists — only show APIs that are actually
        // coded into each service controller AND have credentials configured.
        $airtimeIntegrated   = ['vtpass', 'clubkonnect', 'autopilot', 'legitdataway', 'merrybills', 'payscribe', 'smeplug', 'mtn_ers', 'glo_ers', 'nine_mobile_evc'];
        $airtimeProviders    = array_values(array_intersect($availableProviders, $airtimeIntegrated));

        $dataIntegrated      = ['vtpass', 'clubkonnect', 'autopilot', 'merrybills', 'easyaccess', 'aabaxztech', 'legitdataway', 'globacom', 'mtn_ers', 'glo_ers', 'payscribe', 'smeplug'];
        $dataProviders       = array_values(array_intersect($availableProviders, $dataIntegrated));

        $electricityIntegrated = ['vtpass', 'easyaccess', 'payscribe'];
        $electricityProviders  = array_values(array_intersect($availableProviders, $electricityIntegrated));

        $cableIntegrated     = ['vtpass', 'easyaccess', 'payscribe'];
        $cableProviders      = array_values(array_intersect($availableProviders, $cableIntegrated));

        $epinsIntegrated     = ['vtpass', 'easyaccess', 'primebiller', 'payscribe'];
        $epinsProviders      = array_values(array_intersect($availableProviders, $epinsIntegrated));

        $datacardIntegrated  = ['vtpass'];
        $datacardProviders   = array_values(array_intersect($availableProviders, $datacardIntegrated));

        $airtimePinIntegrated = ['vtpass', 'clubkonnect', 'mtn_ers', 'glo_ers'];
        $airtimePinProviders  = array_values(array_intersect($availableProviders, $airtimePinIntegrated));

        $bettingIntegrated   = ['payscribe'];
        $bettingProviders    = array_values(array_intersect($availableProviders, $bettingIntegrated));

        return view('admin.settings.api', compact(
            's', 'availableProviders',
            'airtimeProviders', 'dataProviders',
            'electricityProviders', 'cableProviders', 'epinsProviders',
            'datacardProviders', 'airtimePinProviders', 'bettingProviders',
            'examPinTypes'
        ));
    }

    public function updateApi(Request $request)
    {
        $data = $request->except(['_token','_method']);
        $mirrorMap = [
            'mtn_sme'                  => 'data_type_mtn_sme',
            'mtn_gifting'              => 'data_type_mtn_gifting',
            'mtn_awoof'                => 'data_type_mtn_awoof',
            'mtn_corporate_gifting'    => 'data_type_mtn_cg',
            'airtel_gifting'           => 'data_type_airtel_gifting',
            'airtel_corporate_gifting' => 'data_type_airtel_cg',
            'airtel_awoof'             => 'data_type_airtel_awoof',
            'glo_awoof'                => 'data_type_glo_awoof',
            'glo_corporate_gifting'    => 'data_type_glo_cg',
            'etisalat_sme'             => 'data_type_etisalat_sme',
            'etisalat_gifting'         => 'data_type_etisalat_gifting',
        ];

        foreach ($data as $key => $value) {
            AppSetting::set($key, $value ?? '');
            if (array_key_exists($key, $mirrorMap)) {
                $mappedValue = ($value === 'Enable') ? '1' : '0';
                AppSetting::set($mirrorMap[$key], $mappedValue);
            }
        }
        return back()->with('success', 'API settings saved successfully.');
    }

    // ── Account Settings ──────────────────────────────────────────────────────

    public function accounts()
    {
        $accounts = \App\Models\BankAccount::orderBy('id')->get();
        return view('admin.settings.accounts', compact('accounts'));
    }

    public function storeAccount(Request $request)
    {
        $request->validate([
            'bank_name'      => 'required|string|max:100',
            'account_number' => 'required|string|max:20',
            'account_name'   => 'required|string|max:100',
            'short_code'     => 'nullable|string|max:20',
        ]);
        \App\Models\BankAccount::create($request->only(['bank_name','account_number','account_name','short_code']));
        return back()->with('success', 'Account added successfully.');
    }

    public function updateAccount(Request $request, $id)
    {
        $account = \App\Models\BankAccount::findOrFail($id);
        $request->validate([
            'bank_name'      => 'required|string|max:100',
            'account_number' => 'required|string|max:20',
            'account_name'   => 'required|string|max:100',
            'short_code'     => 'nullable|string|max:20',
        ]);
        $account->update($request->only(['bank_name','account_number','account_name','short_code']));
        return back()->with('success', 'Account updated successfully.');
    }

    public function destroyAccount($id)
    {
        \App\Models\BankAccount::findOrFail($id)->delete();
        return back()->with('success', 'Account deleted.');
    }

    // ── Cable Plan Settings ───────────────────────────────────────────────────

    public function cablePlans()
    {
        $providers = \App\Models\CableProvider::orderBy('sort_order')->get();
        $plans     = \App\Models\CablePlan::with('provider')
                        ->orderBy('cable_provider_id')->orderBy('sort_order')->get();
        return view('admin.settings.cable-plans', compact('plans', 'providers'));
    }

    public function storeCablePlan(Request $request)
    {
        $request->validate([
            'cable_provider_id' => 'required|exists:cable_providers,id',
            'name'              => 'required|string|max:100',
            'vtpass_id'         => 'required|string|max:100',
            'easyaccess_id'     => 'nullable|string|max:100',
            'payscribe_id'      => 'nullable|string|max:255',
            'amount'            => 'required|numeric|min:0',
            'sort_order'        => 'nullable|integer|min:0',
        ]);
        \App\Models\CablePlan::create([
            'cable_provider_id' => $request->cable_provider_id,
            'name'              => $request->name,
            'vtpass_id'         => $request->vtpass_id,
            'easyaccess_id'     => $request->easyaccess_id,
            'payscribe_id'      => $request->payscribe_id,
            'amount'            => $request->amount,
            'enabled'           => $request->has('enabled') ? (bool)$request->enabled : true,
            'sort_order'        => $request->sort_order ?? 0,
        ]);
        return back()->with('success', 'Cable plan added.');
    }

    public function updateCablePlan(Request $request, $id)
    {
        $plan = \App\Models\CablePlan::findOrFail($id);
        $request->validate([
            'name'      => 'required|string|max:100',
            'vtpass_id' => 'required|string|max:100',
            'amount'    => 'required|numeric|min:0',
        ]);
        $plan->update([
            'cable_provider_id' => $request->cable_provider_id ?? $plan->cable_provider_id,
            'name'              => $request->name,
            'vtpass_id'         => $request->vtpass_id,
            'easyaccess_id'     => $request->easyaccess_id,
            'payscribe_id'      => $request->payscribe_id,
            'amount'            => $request->amount,
            'enabled'           => $request->has('enabled') ? (bool)$request->enabled : $plan->enabled,
            'sort_order'        => $request->sort_order ?? $plan->sort_order,
        ]);
        return back()->with('success', 'Cable plan updated.');
    }

    public function destroyCablePlan($id)
    {
        \App\Models\CablePlan::findOrFail($id)->delete();
        return back()->with('success', 'Cable plan deleted.');
    }

    // ── Data Plan Settings ────────────────────────────────────────────────────

    public function dataPlans($network = 'mtn')
    {
        $networks    = ['mtn' => 'MTN', 'airtel' => 'Airtel', 'glo' => 'Glo', 'etisalat' => '9Mobile'];
        $network     = array_key_exists($network, $networks) ? $network : 'mtn';
        $plans       = \App\Models\DataPlan::where('network_key', $network)
                           ->orderBy('data_type')->orderBy('sort_order')->get();
        $dataTypes   = $plans->pluck('data_type')->unique()->sort()->values();
        return view('admin.settings.data-plans', compact('plans', 'networks', 'network', 'dataTypes'));
    }

    public function storeDataPlan(Request $request)
    {
        $request->validate([
            'network_key'           => 'required|in:mtn,airtel,glo,etisalat',
            'data_type'             => 'required|string|max:50',
            'plan_name'             => 'required|string|max:100',
            'validity'              => 'nullable|string|max:50',
            'vtpass_id'             => 'nullable|string|max:100',
            'clubkonnect_id'        => 'nullable|string|max:100',
            'easyaccess_id'         => 'nullable|string|max:100',
            'aabaxztech_id'         => 'nullable|string|max:100',
            'legitdataway_id'       => 'nullable|string|max:100',
            'globacom_id'           => 'nullable|string|max:100',
            'glo_ers_id'            => 'nullable|string|max:100',
            'autopilot_id'          => 'nullable|string|max:100',
            'merrybills_product_id' => 'nullable|string|max:100',
            'merrybills_id'         => 'nullable|string|max:100',
            'mtn_ers_id'            => 'nullable|string|max:100',
            'payscribe_id'          => 'nullable|string|max:100',
            'smeplug_id'            => 'nullable|string|max:100',
            'amount'                => 'required|numeric|min:0',
            'amount_agent'          => 'nullable|numeric|min:0',
            'sort_order'            => 'nullable|integer|min:0',
        ]);
        \App\Models\DataPlan::create(array_merge(
            $request->only([
                'network_key','data_type','plan_name','validity',
                'vtpass_id','clubkonnect_id','easyaccess_id','aabaxztech_id',
                'legitdataway_id','globacom_id','glo_ers_id','autopilot_id',
                'merrybills_product_id','merrybills_id','mtn_ers_id','payscribe_id','smeplug_id',
                'amount','amount_agent','sort_order',
            ]),
            ['enabled' => $request->boolean('enabled', true)]
        ));
        return back()->with('success', 'Data plan added.');
    }

    public function updateDataPlan(Request $request, $id)
    {
        $plan = \App\Models\DataPlan::findOrFail($id);
        $plan->update(array_merge(
            $request->only([
                'network_key','data_type','plan_name','validity',
                'vtpass_id','clubkonnect_id','easyaccess_id','aabaxztech_id',
                'legitdataway_id','globacom_id','glo_ers_id','autopilot_id',
                'merrybills_product_id','merrybills_id','mtn_ers_id','payscribe_id','smeplug_id',
                'amount','amount_agent','sort_order',
            ]),
            ['enabled' => $request->boolean('enabled', false)]
        ));
        return back()->with('success', 'Data plan updated.');
    }

    public function destroyDataPlan($id)
    {
        \App\Models\DataPlan::findOrFail($id)->delete();
        return back()->with('success', 'Data plan deleted.');
    }

    // ── Exam Pin Settings ─────────────────────────────────────────────────────

    public function examPins()
    {
        $examPins = ExamPinType::orderBy('id')->get();
        return view('admin.settings.exam-pins', compact('examPins'));
    }

    public function storeExamPin(Request $request)
    {
        $request->merge([
            'slug' => strtolower(trim((string) $request->input('slug'))),
        ]);

        $validated = $request->validate([
            'name'                    => 'required|string|max:120',
            'slug'                    => 'required|string|max:50|alpha_dash|unique:exam_pin_types,slug',
            'amount'                  => 'required|numeric|min:0',
            'vtpass_service_id'       => 'nullable|string|max:100',
            'easyaccess_endpoint'     => 'nullable|string|max:120',
            'primebiller_provider_id' => 'nullable|integer|min:0',
            'payscribe_service_id'    => 'nullable|string|max:100',
            'instructions'            => 'nullable|string|max:1000',
        ]);

        ExamPinType::create(array_merge($validated, [
            'is_active' => $request->boolean('is_active', true),
        ]));

        return back()->with('success', 'Exam PIN type added.');
    }

    public function updateExamPin(Request $request, $id)
    {
        $examPin = ExamPinType::findOrFail($id);

        $request->merge([
            'slug' => strtolower(trim((string) $request->input('slug'))),
        ]);

        $validated = $request->validate([
            'name'                    => 'required|string|max:120',
            'slug'                    => 'required|string|max:50|alpha_dash|unique:exam_pin_types,slug,' . $examPin->id,
            'amount'                  => 'required|numeric|min:0',
            'vtpass_service_id'       => 'nullable|string|max:100',
            'easyaccess_endpoint'     => 'nullable|string|max:120',
            'primebiller_provider_id' => 'nullable|integer|min:0',
            'payscribe_service_id'    => 'nullable|string|max:100',
            'instructions'            => 'nullable|string|max:1000',
        ]);

        $examPin->update(array_merge($validated, [
            'is_active' => $request->boolean('is_active', false),
        ]));

        return back()->with('success', 'Exam PIN type updated.');
    }

    public function destroyExamPin($id)
    {
        ExamPinType::findOrFail($id)->delete();
        return back()->with('success', 'Exam PIN type deleted.');
    }

    // ── Onboarding Slides Settings ───────────────────────────────────────────

    public function onboardingSlides()
    {
        $slides = OnboardingSlide::orderBy('sort_order')->orderBy('id')->get();
        return view('admin.settings.onboarding', compact('slides'));
    }

    public function storeOnboardingSlide(Request $request)
    {
        $request->validate([
            'title'       => 'required|string|max:150',
            'description' => 'required|string|max:500',
            'image'       => 'nullable|image|max:2048',
            'sort_order'  => 'nullable|integer|min:0',
        ]);

        $imagePath = null;
        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            $imagePath = $request->file('image')->store('onboarding', 'public');
        }

        OnboardingSlide::create([
            'title'       => $request->title,
            'description' => $request->description,
            'image'       => $imagePath,
            'sort_order'  => $request->sort_order ?? 0,
            'is_active'   => $request->boolean('is_active', true),
        ]);

        return back()->with('success', 'Onboarding slide created successfully.');
    }

    public function updateOnboardingSlide(Request $request, $id)
    {
        $slide = OnboardingSlide::findOrFail($id);
        $request->validate([
            'title'       => 'required|string|max:150',
            'description' => 'required|string|max:500',
            'image'       => 'nullable|image|max:2048',
            'sort_order'  => 'nullable|integer|min:0',
        ]);

        if ($request->hasFile('image') && $request->file('image')->isValid()) {
            if ($slide->image && Storage::disk('public')->exists($slide->image)) {
                Storage::disk('public')->delete($slide->image);
            }
            $slide->image = $request->file('image')->store('onboarding', 'public');
        }

        $slide->update([
            'title'       => $request->title,
            'description' => $request->description,
            'sort_order'  => $request->sort_order ?? $slide->sort_order,
            'is_active'   => $request->boolean('is_active', false),
        ]);

        return back()->with('success', 'Onboarding slide updated successfully.');
    }

    public function destroyOnboardingSlide($id)
    {
        $slide = OnboardingSlide::findOrFail($id);
        if ($slide->image && Storage::disk('public')->exists($slide->image)) {
            Storage::disk('public')->delete($slide->image);
        }
        $slide->delete();
        return back()->with('success', 'Onboarding slide deleted.');
    }
}

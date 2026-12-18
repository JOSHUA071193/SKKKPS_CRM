<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\Lead;
use App\Services\NurtureScheduler;
use App\Services\WhatsAppSettings;
use App\Support\SchoolYear;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class LeadController extends Controller
{
    public function create(Request $request): View
    {
        // Simpan atribusi kampanye dari link (?src=kkcup&utm_campaign=...) di session,
        // supaya tetap terbawa walau pengunjung me-refresh halaman.
        foreach (['src', 'utm_source', 'utm_medium', 'utm_campaign'] as $key) {
            if ($request->filled($key)) {
                $request->session()->put("crm.$key", Str::limit((string) $request->query($key), 50, ''));
            }
        }

        if (! $request->session()->has('crm.referrer') && $request->headers->get('referer')) {
            $request->session()->put('crm.referrer', Str::limit($request->headers->get('referer'), 250, ''));
        }

        // ?jenjang=SMP atau ?jenjang=KB-TK,SD-1 → langsung tercentang
        $preselected = array_filter(explode(',', (string) $request->query('jenjang')));

        return view('public.landing', [
            'levels' => config('crm.levels'),
            'levelHints' => config('crm.level_hints', []),
            'schoolYears' => SchoolYear::options(),
            'heardFromOptions' => config('crm.heard_from_options'),
            'tracking' => $request->session()->get('crm', []),
            'preselectedLevels' => $preselected,
        ]);
    }

    public function store(StoreLeadRequest $request, NurtureScheduler $scheduler): RedirectResponse
    {
        $data = $request->validated();
        $tracking = $request->session()->get('crm', []);

        // Sumber kampanye dari link (?src= / utm_source). "Tahu SKKKPS dari" disimpan terpisah.
        $source = $this->resolveSource(
            $data['src'] ?? $tracking['src'] ?? $data['utm_source'] ?? $tracking['utm_source'] ?? null,
        );
        $heardFrom = array_values(array_unique($data['heard_from'] ?? []));

        $attributes = [
            'parent_name' => $data['parent_name'],
            'levels' => array_values(array_unique($data['levels'])),
            'school_year' => $data['school_year'],
            'current_school' => $data['current_school'] ?? null,
            'interest_open_house' => (bool) ($data['interest_open_house'] ?? false),
            'interest_kk_fair' => (bool) ($data['interest_kk_fair'] ?? false),
            'heard_from' => $heardFrom ?: null,
            'heard_from_other' => in_array('lainnya', $heardFrom, true) ? ($data['heard_from_other'] ?? null) : null,
            'source' => $source,
            'utm_source' => $data['utm_source'] ?? $tracking['utm_source'] ?? $tracking['src'] ?? null,
            'utm_medium' => $data['utm_medium'] ?? $tracking['utm_medium'] ?? null,
            'utm_campaign' => $data['utm_campaign'] ?? $tracking['utm_campaign'] ?? null,
            'referrer' => $tracking['referrer'] ?? null,
            'consent_whatsapp' => true,
            'consent_at' => now(),
            'privacy_accepted_at' => now(),
            'opted_out_at' => null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 250, ''),
        ];

        // Nomor WhatsApp yang sama dianggap keluarga/lead yang sama (isi ulang formulir).
        $lead = Lead::query()->where('whatsapp', $data['whatsapp'])->latest('id')->first();

        if ($lead) {
            // Gabungkan jenjang lama + baru (mis. kakak & adik didaftarkan bergantian).
            $attributes['levels'] = array_values(array_unique([...($lead->levels ?? []), ...$attributes['levels']]));

            // Mengisi ulang formulir + mencentang persetujuan = bersedia dihubungi lagi.
            $lead->fill(array_filter($attributes, fn ($v) => $v !== null));
            $lead->opted_out_at = null;
            $lead->save();
        } else {
            $lead = Lead::create($attributes + ['whatsapp' => $data['whatsapp'], 'status' => 'baru']);
            $scheduler->scheduleForNewLead($lead);
        }

        $request->session()->put('crm.last_lead', [
            'id' => $lead->id,
            'name' => $lead->parent_name,
            'level' => $lead->levelsLabel(', '),
            'school_year' => $lead->school_year,
        ]);

        return redirect()->route('lead.thanks');
    }

    public function thanks(Request $request): View|RedirectResponse
    {
        $last = $request->session()->get('crm.last_lead');

        if (! $last) {
            return redirect()->route('lead.create');
        }

        $year = ! empty($last['school_year']) ? ' tahun ajaran '.str_replace('-', '/', $last['school_year']) : '';
        $text = "Halo {$this->schoolShort()}, saya {$last['name']}. Saya sudah mengisi formulir informasi PMB jenjang {$last['level']}{$year} (kode #{$last['id']}).";

        return view('public.thanks', [
            'name' => $last['name'],
            // Nomor pengirim yang tersambung di menu Koneksi WhatsApp (ikut berganti saat nomor resmi dipasang).
            'waUrl' => 'https://wa.me/'.app(WhatsAppSettings::class)->contactNumber().'?text='.rawurlencode($text),
        ]);
    }

    /** Halaman kebijakan privasi (dibuka langsung tanpa JavaScript, atau via popup di formulir). */
    public function privacy(): View
    {
        return view('public.privacy');
    }

    protected function resolveSource(?string $campaignSource): ?string
    {
        $sources = config('crm.sources');
        $aliases = config('crm.source_aliases');

        if ($campaignSource) {
            $code = Str::lower(trim($campaignSource));
            $code = $aliases[$code] ?? $code;

            if (array_key_exists($code, $sources)) {
                return $code;
            }
        }

        return $campaignSource ? 'lainnya' : null;
    }

    protected function schoolShort(): string
    {
        return config('crm.school_short');
    }
}

<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="utf-8">
    <title>{{ $report['title'] ?? 'Teknik SEO Denetim Raporu' }}</title>
    <style>
        body {
            font-family: DejaVu Sans, sans-serif;
            color: #1e293b;
            margin: 0;
            padding: 20px;
            font-size: 12px;
            line-height: 1.5;
        }
        .header {
            border-bottom: 2px solid #4f46e5;
            padding-bottom: 15px;
            margin-bottom: 25px;
        }
        .header h1 {
            color: #4f46e5;
            margin: 0 0 5px 0;
            font-size: 22px;
        }
        .meta-info {
            color: #64748b;
            font-size: 11px;
        }
        .stats-grid {
            margin-bottom: 25px;
            width: 100%;
        }
        .stat-box {
            background-color: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 12px;
            text-align: center;
            display: inline-block;
            width: 22%;
            margin-right: 2%;
            box-sizing: border-box;
        }
        .stat-value {
            font-size: 20px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 5px;
        }
        .stat-label {
            font-size: 10px;
            color: #64748b;
            text-transform: uppercase;
        }
        .score-good { color: #16a34a; }
        .score-warn { color: #d97706; }
        .score-bad { color: #dc2626; }
        .section-title {
            font-size: 15px;
            font-weight: bold;
            color: #0f172a;
            border-bottom: 1px solid #cbd5e1;
            padding-bottom: 5px;
            margin-top: 25px;
            margin-bottom: 12px;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin-top: 10px;
        }
        th, td {
            border: 1px solid #e2e8f0;
            padding: 8px;
            text-align: left;
        }
        th {
            background-color: #f1f5f9;
            color: #475569;
            font-size: 11px;
        }
        .badge-critical {
            background-color: #fee2e2;
            color: #991b1b;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: bold;
        }
        .badge-warning {
            background-color: #fef3c7;
            color: #92400e;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: bold;
        }
        .badge-notice {
            background-color: #e0e7ff;
            color: #3730a3;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 10px;
            font-weight: bold;
        }
        .footer {
            margin-top: 40px;
            border-top: 1px solid #e2e8f0;
            padding-top: 10px;
            text-align: center;
            font-size: 10px;
            color: #94a3b8;
        }
    </style>
</head>
<body>

<div class="header">
    <h1>{{ $workspace->name }} — Teknik SEO Raporu</h1>
    <div class="meta-info">
        <strong>Proje:</strong> {{ $project->name }} ({{ $project->domain }}) &bull; 
        <strong>Tarama Tarihi:</strong> {{ $generated_at }} &bull; 
        <strong>Rapor ID:</strong> #{{ $crawl->id }}
    </div>
</div>

@php
    $scoreClass = fn ($score) => $score >= 80 ? 'score-good' : ($score >= 50 ? 'score-warn' : 'score-bad');
    $severityBadge = ['critical' => ['badge-critical', 'KRİTİK'], 'warning' => ['badge-warning', 'UYARI'], 'notice' => ['badge-notice', 'ÖNERİ']];
    $quadrantLabel = ['quick_win' => 'Hızlı kazanım', 'major' => 'Büyük iş', 'fill_in' => 'Küçük iş', 'later' => 'Sonraya'];
@endphp

{{-- Page 1: executive summary --}}
<div class="section-title" style="margin-top: 0;">Yönetici Özeti</div>
<div class="stats-grid">
    <div class="stat-box">
        <div class="stat-label">SEO Sağlık Puanı</div>
        <div class="stat-value {{ $scoreClass($stats['health_score']) }}">{{ $stats['health_score'] }}</div>
    </div>
    <div class="stat-box">
        <div class="stat-label">AI Bulunurluk Puanı</div>
        <div class="stat-value {{ $aiAudit ? $scoreClass($aiAudit->score) : '' }}">{{ $aiAudit ? $aiAudit->score : '—' }}</div>
    </div>
    <div class="stat-box">
        <div class="stat-label">Taranan Sayfa</div>
        <div class="stat-value">{{ $stats['total_pages'] }}</div>
    </div>
    <div class="stat-box" style="margin-right: 0;">
        <div class="stat-label">Kritik / Uyarı</div>
        <div class="stat-value"><span class="score-bad">{{ $stats['critical_count'] }}</span> / <span class="score-warn">{{ $stats['warning_count'] }}</span></div>
    </div>
</div>

@if($comparison)
<p class="meta-info">
    Önceki taramaya (#{{ $comparison['previous_id'] }}, puan {{ $comparison['previous_score'] ?? '—' }}) göre:
    <strong>{{ count($comparison['new']) }}</strong> yeni sorun türü, <strong>{{ count($comparison['resolved']) }}</strong> çözülen,
    <strong>{{ count($comparison['recurring']) }}</strong> devam eden.
</p>
@endif

<div class="section-title">Önce Yapılacak 5 Aksiyon</div>
<table>
    <thead>
        <tr><th style="width: 5%;">#</th><th style="width: 35%;">Sorun</th><th style="width: 15%;">Etki / Efor</th><th style="width: 45%;">Ne yapılmalı</th></tr>
    </thead>
    <tbody>
        @forelse($actions as $i => $action)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>
                <span class="{{ $severityBadge[$action['severity']][0] }}">{{ $severityBadge[$action['severity']][1] }}</span>
                <strong>{{ $action['title'] }}</strong><br>
                <small style="color: #64748b;">{{ $action['affected_pages_count'] }} sayfa &bull; {{ $quadrantLabel[$action['quadrant']] }}</small>
            </td>
            <td>{{ $action['impact'] }}/5 &bull; {{ $action['effort'] }}/5</td>
            <td>{{ $action['recommendation'] }}</td>
        </tr>
        @empty
        <tr><td colspan="4" style="text-align: center; color: #64748b;">Bu taramada sorun bulunamadı.</td></tr>
        @endforelse
    </tbody>
</table>

<div style="page-break-after: always;"></div>

{{-- Page 2+: details --}}
<div class="section-title">Kategori Kırılımı</div>
<table>
    <thead><tr><th>Kategori</th><th>Puan</th><th>Ağırlık</th></tr></thead>
    <tbody>
        @foreach($categories as $category => $score)
        <tr>
            <td style="text-transform: capitalize;">{{ $category }}</td>
            <td class="{{ $scoreClass($score) }}"><strong>{{ $score }}</strong></td>
            <td>%{{ $weights[$category] ?? 0 }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

@if($aiAudit)
<div class="section-title">AI Bulunurluk ({{ $aiAudit->score }}/100)</div>
<table>
    <thead><tr><th style="width: 25%;">Bileşen</th><th style="width: 12%;">Puan</th><th>En büyük puan kaybı ve çözüm</th></tr></thead>
    <tbody>
        @foreach($aiAudit->breakdown as $component)
        <tr>
            <td><strong>{{ $component['label'] }}</strong></td>
            <td class="{{ $scoreClass($component['score'] * 5) }}">{{ $component['score'] }}/{{ $component['max'] }}</td>
            <td>
                @if(! empty($component['losses']))
                    {{ $component['losses'][0]['reason'] }}<br><small style="color: #16a34a;">&rarr; {{ $component['losses'][0]['fix'] }}</small>
                @else
                    Tam puan.
                @endif
            </td>
        </tr>
        @endforeach
    </tbody>
</table>
@endif

@if($comparison)
<div class="section-title">Tarama Karşılaştırması</div>
<table>
    <thead><tr><th style="width: 20%;">Durum</th><th>Kural kodları</th></tr></thead>
    <tbody>
        <tr><td class="score-bad">Yeni ({{ count($comparison['new']) }})</td><td>{{ implode(', ', $comparison['new']) ?: '—' }}</td></tr>
        <tr><td class="score-good">Çözülen ({{ count($comparison['resolved']) }})</td><td>{{ implode(', ', $comparison['resolved']) ?: '—' }}</td></tr>
        <tr><td class="score-warn">Devam eden ({{ count($comparison['recurring']) }})</td><td>{{ implode(', ', $comparison['recurring']) ?: '—' }}</td></tr>
    </tbody>
</table>
@endif

<div class="section-title">Tüm Sorun Grupları</div>
<table>
    <thead><tr><th style="width: 12%;">Önem</th><th style="width: 38%;">Sorun</th><th style="width: 12%;">Sayfa</th><th style="width: 13%;">Etki/Efor</th><th style="width: 25%;">Örnek URL</th></tr></thead>
    <tbody>
        @foreach($groups as $group)
        <tr>
            <td><span class="{{ $severityBadge[$group['severity']][0] }}">{{ $severityBadge[$group['severity']][1] }}</span></td>
            <td><strong>{{ $group['title'] }}</strong><br><small style="color: #64748b;">{{ $group['rule_code'] }} &bull; {{ $group['category'] }}</small></td>
            <td>{{ $group['affected_pages_count'] }}</td>
            <td>{{ $group['impact'] }}/{{ $group['effort'] }}</td>
            <td><small style="color: #64748b; word-break: break-all;">{{ $group['sample_urls'][0] ?? '—' }}</small></td>
        </tr>
        @endforeach
    </tbody>
</table>

<div class="footer">
    Seovy Teknik SEO Platformu tarafından üretilmiştir &bull; {{ date('Y') }}
</div>

</body>
</html>

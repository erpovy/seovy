// Shared display helpers for crawl findings (table rows and the detail panel)
type Translate = (key: string, params?: Record<string, string | number>) => string;

export const formatUrlPath = (url?: string): string => {
    if (!url) return '';
    try {
        const u = new URL(url);
        return u.pathname + (u.search || '') || '/';
    } catch {
        return url;
    }
};

export const severityBadgeClass = (severity: string): string =>
    severity === 'critical'
        ? 'bg-rose-500/10 text-rose-400 border border-rose-500/20'
        : severity === 'warning'
          ? 'bg-amber-500/10 text-amber-400 border border-amber-500/20'
          : 'bg-indigo-500/10 text-indigo-400 border border-indigo-500/20';

export const statusBadgeClass = (status: number): string =>
    status === 200
        ? 'bg-emerald-500/10 text-emerald-400 border border-emerald-500/20'
        : 'bg-rose-500/10 text-rose-400 border border-rose-500/20';

export const formatEvidenceSummary = (finding: any, t: Translate): string | null => {
    const ev = finding.evidence;
    if (!ev) return null;

    switch (finding.rule_code) {
        case 'TITLE_TOO_SHORT':
        case 'TITLE_TOO_LONG':
            return `${t('crawls.evidence_current')}: "${ev.title || ''}" (${ev.length} ${t('crawls.chars')}) • ${t('crawls.recommended_title_len')}`;
        case 'TITLE_MISSING':
            return t('crawls.evidence_title_missing');
        case 'META_DESCRIPTION_TOO_SHORT':
        case 'META_DESCRIPTION_TOO_LONG':
            return `${t('crawls.evidence_current')}: ${ev.length} ${t('crawls.chars')} • ${t('crawls.recommended_meta_len')}`;
        case 'H1_MISSING':
            return t('crawls.evidence_h1_missing');
        case 'H1_MULTIPLE':
            return `${ev.h1_tags ? ev.h1_tags.length : ev.count || 2} ${t('crawls.evidence_h1_found')}`;
        case 'IMAGES_MISSING_ALT':
            return `${ev.missing_alt_count} / ${ev.total_images || '?'} ${t('crawls.evidence_missing_alt')}`;
        case 'CONTENT_THIN':
            return `${ev.word_count} ${t('crawls.words')} • ${t('crawls.min_words')}`;
        case 'STATUS_4XX_CLIENT_ERROR':
        case 'STATUS_5XX_SERVER_ERROR':
            return `HTTP ${ev.status_code}`;
    }
    // Site-wide rules: show the affected URLs/reason as-is
    if (ev.broken_links) return ev.broken_links.map((l: any) => `${l.url} (${l.status_code || '—'})`).join(' • ');
    if (ev.other_urls) return ev.other_urls.join(' • ');
    if (ev.problem) return `${ev.canonical || ev.sitemap_url} → ${ev.problem}`;
    if (ev.error) return ev.error;
    if (ev.url) return ev.url;
    return null;
};

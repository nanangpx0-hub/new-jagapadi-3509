import { useState } from 'react';
import { Check, ClipboardCopy, Download, Printer, Share2 } from 'lucide-react';

interface NarrativeItem {
  district_id: number;
  district_code: string;
  district_name: string;
  narrative: string;
}

interface NarrativeCardsProps {
  narratives: NarrativeItem[];
  csvUrl: string;
  xlsxUrl: string;
  printUrl: string;
}

/**
 * Format teks narasi dengan highlighting cerdas untuk arah perubahan dan angka penting.
 */
function HighlightedNarrative({ text }: { text: string }) {
  // Regex untuk memecah kata perubahan seperti naik, turun, meningkat, menurun, selisih
  const parts = text.split(/(\b(?:naik|meningkat|bertambah|turun|menurun|berkurang)\b|\d+(?:[.,]\d+)?%?|\b(?:Ha|ton|laporan)\b)/gi);

  return (
    <span>
      {parts.map((part, idx) => {
        const lower = part.toLowerCase();
        if (lower === 'naik' || lower === 'meningkat' || lower === 'bertambah') {
          return (
            <span
              key={idx}
              className="inline-flex items-center gap-0.5 font-bold text-emerald-700 dark:text-emerald-400 bg-emerald-100/60 dark:bg-emerald-950/40 px-1 py-0.2 rounded"
            >
              ▲ {part}
            </span>
          );
        }
        if (lower === 'turun' || lower === 'menurun' || lower === 'berkurang') {
          return (
            <span
              key={idx}
              className="inline-flex items-center gap-0.5 font-bold text-red-700 dark:text-red-400 bg-red-100/60 dark:bg-red-950/40 px-1 py-0.2 rounded"
            >
              ▼ {part}
            </span>
          );
        }
        if (/^\d+(?:[.,]\d+)?%?$/.test(part)) {
          return (
            <strong key={idx} className="font-mono text-tinta font-bold">
              {part}
            </strong>
          );
        }
        return <span key={idx}>{part}</span>;
      })}
    </span>
  );
}

export function NarrativeCards({ narratives, csvUrl, xlsxUrl, printUrl }: NarrativeCardsProps) {
  const [copiedId, setCopiedId] = useState<number | string | null>(null);
  const [allCopied, setAllCopied] = useState(false);

  // Pisahkan Kabupaten Jember (paling atas) dan kecamatan lainnya
  const regencyNarrative = narratives.find(
    (n) => n.district_id === 0 || n.district_code === '3509' || n.district_name.toLowerCase().includes('kabupaten')
  );
  const districtNarratives = narratives.filter((n) => n !== regencyNarrative);

  const copySingle = async (id: number | string, text: string) => {
    try {
      await navigator.clipboard.writeText(text);
      setCopiedId(id);
      setTimeout(() => setCopiedId(null), 2000);
    } catch {
      setCopiedId(null);
    }
  };

  const copyAll = async () => {
    try {
      const fullText = narratives.map((n) => `${n.district_name} (${n.district_code}):\n${n.narrative}`).join('\n\n');
      await navigator.clipboard.writeText(fullText);
      setAllCopied(true);
      setTimeout(() => setAllCopied(false), 2000);
    } catch {
      setAllCopied(false);
    }
  };

  return (
    <div className="rounded-xl border border-garis bg-panel shadow-sm p-4 sm:p-5">
      {/* Header & Export Actions */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-garis pb-4">
        <div>
          <h2 className="text-sm font-bold text-tinta">Generator Narasi Fenomena BPS</h2>
          <p className="text-[11px] text-tinta3">
            Narasi komparatif deterministik siap pakai untuk Berita Resmi Statistik (BRS) dan laporan pimpinan.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            type="button"
            onClick={copyAll}
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-garis bg-panel2 px-3 py-1.5 text-xs font-bold text-tinta hover:border-cta hover:text-cta transition-colors"
          >
            {allCopied ? <Check size={14} className="text-emerald-600" /> : <ClipboardCopy size={14} />}
            <span>{allCopied ? 'Semua Tersalin' : 'Salin Semua'}</span>
          </button>

          <a
            href={csvUrl}
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-garis bg-panel2 px-3 py-1.5 text-xs font-bold text-tinta hover:border-cta hover:text-cta transition-colors"
          >
            <Download size={14} /> <span>CSV</span>
          </a>

          <a
            href={xlsxUrl}
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg bg-cta px-3 py-1.5 text-xs font-bold text-ctafg hover:bg-sawah800 transition-colors shadow-2xs"
          >
            <Download size={14} /> <span>XLSX Bergrafik</span>
          </a>

          <a
            href={printUrl}
            target="_blank"
            rel="noopener noreferrer"
            className="no-print inline-flex min-h-9 items-center gap-1.5 rounded-lg border border-garis bg-panel2 px-3 py-1.5 text-xs font-bold text-cta hover:bg-garis transition-colors"
            title="Buka tampilan cetak PDF resolusi tinggi"
          >
            <Printer size={14} /> <span>Unduh PDF</span>
          </a>
        </div>
      </div>

      <div className="mt-4 space-y-3.5">
        {/* Kartu Kabupaten Jember (Paling Atas & Lebih Menonjol) */}
        {regencyNarrative && (
          <div className="rounded-xl border-2 border-cta/40 bg-cta/5 p-4 shadow-sm transition-all">
            <div className="flex items-center justify-between pb-2 border-b border-cta/20">
              <div className="flex items-center gap-2">
                <span className="rounded-md bg-cta px-2 py-0.5 text-[10px] font-bold text-ctafg uppercase tracking-wider">
                  Agregat Utama
                </span>
                <h3 className="text-sm font-bold text-tinta">
                  {regencyNarrative.district_name} ({regencyNarrative.district_code})
                </h3>
              </div>
              <button
                type="button"
                onClick={() => copySingle(regencyNarrative.district_id, regencyNarrative.narrative)}
                className="inline-flex items-center gap-1 rounded-md border border-cta/30 bg-panel px-2.5 py-1 text-xs font-semibold text-cta hover:bg-cta hover:text-ctafg transition-colors"
              >
                {copiedId === regencyNarrative.district_id ? <Check size={13} /> : <Share2 size={13} />}
                <span>{copiedId === regencyNarrative.district_id ? 'Tersalin' : 'Salin'}</span>
              </button>
            </div>
            <p className="mt-2.5 text-xs sm:text-sm leading-relaxed text-tinta">
              <HighlightedNarrative text={regencyNarrative.narrative} />
            </p>
          </div>
        )}

        {/* Kartu Narasi Kecamatan-Kecamatan */}
        <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
          {districtNarratives.map((item) => (
            <div
              key={`${item.district_id}-${item.district_code}`}
              className="rounded-lg border border-garis bg-panel2/50 p-3.5 hover:border-cta/40 transition-colors"
            >
              <div className="flex items-center justify-between pb-1.5 border-b border-garis">
                <h4 className="text-xs font-bold text-tinta">
                  <span className="font-mono text-[10px] text-tinta3 mr-1">{item.district_code}</span>
                  {item.district_name}
                </h4>
                <button
                  type="button"
                  onClick={() => copySingle(item.district_id, item.narrative)}
                  className="rounded-md p-1 text-tinta3 hover:bg-panel hover:text-cta transition-colors"
                  title={`Salin narasi ${item.district_name}`}
                >
                  {copiedId === item.district_id ? <Check size={13} className="text-emerald-600" /> : <ClipboardCopy size={13} />}
                </button>
              </div>
              <p className="mt-2 text-xs leading-relaxed text-tinta2">
                <HighlightedNarrative text={item.narrative} />
              </p>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}

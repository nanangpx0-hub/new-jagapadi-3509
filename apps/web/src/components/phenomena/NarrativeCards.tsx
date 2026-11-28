import { useState } from 'react';
import { Check, ClipboardCopy, Download, Printer, Share2 } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';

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
              className="inline-flex items-center gap-0.5 rounded bg-emerald-100/60 px-1 py-0.2 font-bold text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400"
            >
              ▲ {part}
            </span>
          );
        }
        if (lower === 'turun' || lower === 'menurun' || lower === 'berkurang') {
          return (
            <span
              key={idx}
              className="inline-flex items-center gap-0.5 rounded bg-red-100/60 px-1 py-0.2 font-bold text-red-700 dark:bg-red-950/40 dark:text-red-400"
            >
              ▼ {part}
            </span>
          );
        }
        if (/^\d+(?:[.,]\d+)?%?$/.test(part)) {
          return (
            <strong key={idx} className="font-mono font-bold text-tinta">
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
    <Card className="border-garis bg-panel p-4 shadow-sm sm:p-5">
      {/* Header & Export Actions */}
      <CardHeader className="flex flex-col justify-between gap-3 space-y-0 border-b border-garis p-0 pb-4 sm:flex-row sm:items-center">
        <div>
          <h2 className="text-sm font-bold text-tinta">Generator Narasi Fenomena BPS</h2>
          <p className="text-[11px] text-tinta3">
            Narasi komparatif deterministik siap pakai untuk Berita Resmi Statistik (BRS) dan laporan pimpinan.
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button
            type="button"
            variant="outline"
            onClick={copyAll}
            className="h-auto min-h-9 gap-1.5 rounded-lg border-garis bg-panel2 px-3 py-1.5 text-xs font-bold text-tinta hover:border-cta hover:text-cta [&_svg]:size-3.5"
          >
            {allCopied ? <Check size={14} className="text-emerald-600" /> : <ClipboardCopy size={14} />}
            <span>{allCopied ? 'Semua Tersalin' : 'Salin Semua'}</span>
          </Button>

          <Button asChild variant="outline" className="h-auto min-h-9 gap-1.5 rounded-lg border-garis bg-panel2 px-3 py-1.5 text-xs font-bold text-tinta hover:border-cta hover:text-cta [&_svg]:size-3.5">
            <a href={csvUrl}>
              <Download size={14} /> <span>CSV</span>
            </a>
          </Button>

          <Button asChild className="h-auto min-h-9 gap-1.5 rounded-lg bg-cta px-3 py-1.5 text-xs font-bold text-ctafg shadow-2xs hover:bg-sawah800 [&_svg]:size-3.5">
            <a href={xlsxUrl}>
              <Download size={14} /> <span>XLSX Bergrafik</span>
            </a>
          </Button>

          <Button
            asChild
            variant="outline"
            className="no-print h-auto min-h-9 gap-1.5 rounded-lg border-garis bg-panel2 px-3 py-1.5 text-xs font-bold text-cta hover:bg-garis [&_svg]:size-3.5"
          >
            <a
              href={printUrl}
              target="_blank"
              rel="noopener noreferrer"
              title="Buka tampilan cetak PDF resolusi tinggi"
            >
              <Printer size={14} /> <span>Unduh PDF</span>
            </a>
          </Button>
        </div>
      </CardHeader>

      <div className="mt-4 space-y-3.5">
        {/* Kartu Kabupaten Jember (Paling Atas & Lebih Menonjol) */}
        {regencyNarrative && (
          <Card className="rounded-xl border-2 border-cta/40 bg-cta/5 p-4 shadow-sm transition-all">
            <div className="flex items-center justify-between border-b border-cta/20 pb-2">
              <div className="flex items-center gap-2">
                <Badge className="rounded-md bg-cta px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-ctafg">
                  Agregat Utama
                </Badge>
                <h3 className="text-sm font-bold text-tinta">
                  {regencyNarrative.district_name} ({regencyNarrative.district_code})
                </h3>
              </div>
              <Button
                type="button"
                variant="outline"
                size="sm"
                onClick={() => copySingle(regencyNarrative.district_id, regencyNarrative.narrative)}
                className="h-auto gap-1 rounded-md border-cta/30 bg-panel px-2.5 py-1 text-xs font-semibold text-cta hover:bg-cta hover:text-ctafg [&_svg]:size-3.5"
              >
                {copiedId === regencyNarrative.district_id ? <Check size={13} /> : <Share2 size={13} />}
                <span>{copiedId === regencyNarrative.district_id ? 'Tersalin' : 'Salin'}</span>
              </Button>
            </div>
            <p className="mt-2.5 text-xs leading-relaxed text-tinta sm:text-sm">
              <HighlightedNarrative text={regencyNarrative.narrative} />
            </p>
          </Card>
        )}

        {/* Kartu Narasi Kecamatan-Kecamatan */}
        <div className="grid grid-cols-1 gap-3 md:grid-cols-2">
          {districtNarratives.map((item) => (
            <Card
              key={`${item.district_id}-${item.district_code}`}
              className="rounded-lg border-garis bg-panel2/50 p-3.5 transition-colors hover:border-cta/40"
            >
              <div className="flex items-center justify-between border-b border-garis pb-1.5">
                <h4 className="text-xs font-bold text-tinta">
                  <span className="mr-1 font-mono text-[10px] text-tinta3">{item.district_code}</span>
                  {item.district_name}
                </h4>
                <Button
                  type="button"
                  variant="ghost"
                  size="icon-sm"
                  onClick={() => copySingle(item.district_id, item.narrative)}
                  title={`Salin narasi ${item.district_name}`}
                  className="h-auto w-auto rounded-md p-1 text-tinta3 hover:bg-panel hover:text-cta [&_svg]:size-3.5"
                >
                  {copiedId === item.district_id ? <Check size={13} className="text-emerald-600" /> : <ClipboardCopy size={13} />}
                </Button>
              </div>
              <p className="mt-2 text-xs leading-relaxed text-tinta2">
                <HighlightedNarrative text={item.narrative} />
              </p>
            </Card>
          ))}
        </div>
      </div>
    </Card>
  );
}

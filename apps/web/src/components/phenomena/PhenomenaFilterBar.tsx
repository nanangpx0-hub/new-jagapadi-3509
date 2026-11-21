import { useState } from 'react';
import { Filter, ChevronDown, ChevronUp, RotateCcw, X } from 'lucide-react';

interface DistrictOption {
  id: number;
  code: string;
  name: string;
}

interface FilterBarProps {
  year: string;
  setYear: (v: string) => void;
  month: string;
  setMonth: (v: string) => void;
  subround: string;
  setSubround: (v: string) => void;
  quarter: string;
  setQuarter: (v: string) => void;
  commodity: string;
  setCommodity: (v: string) => void;
  districtId: string;
  setDistrictId: (v: string) => void;
  districts: DistrictOption[];
}

const MONTHS = [
  [1, 'Januari'], [2, 'Februari'], [3, 'Maret'], [4, 'April'], [5, 'Mei'], [6, 'Juni'],
  [7, 'Juli'], [8, 'Agustus'], [9, 'September'], [10, 'Oktober'], [11, 'November'], [12, 'Desember'],
] as const;

const COMMODITIES = ['Jagung', 'Kedelai', 'Tembakau', 'Tebu', 'Edamame', 'Cabai', 'Hortikultura', 'Lainnya'];

const selectClass =
  'min-h-10 w-full rounded-lg border border-garis bg-panel2 px-2.5 py-1.5 text-xs text-tinta font-medium focus:outline-none focus:ring-2 focus:ring-cta transition-colors';
const labelClass = 'block text-[10px] font-bold uppercase tracking-wider text-tinta3 mb-1';

export function PhenomenaFilterBar({
  year,
  setYear,
  month,
  setMonth,
  subround,
  setSubround,
  quarter,
  setQuarter,
  commodity,
  setCommodity,
  districtId,
  setDistrictId,
  districts,
}: FilterBarProps) {
  const currentYear = new Date().getFullYear();
  const [isOpenMobile, setIsOpenMobile] = useState(false);

  // Filter aktif sebagai chip
  const activeChips: Array<{ label: string; onClear: () => void }> = [];
  activeChips.push({ label: `Tahun ${year}`, onClear: () => setYear(String(currentYear)) });
  if (month) {
    const mName = MONTHS.find(([m]) => String(m) === month)?.[1] ?? `Bulan ${month}`;
    activeChips.push({ label: mName, onClear: () => setMonth('') });
  }
  if (subround) {
    activeChips.push({ label: `Subround ${subround}`, onClear: () => setSubround('') });
  }
  if (quarter) {
    activeChips.push({ label: `Triwulan ${quarter}`, onClear: () => setQuarter('') });
  }
  if (commodity && commodity !== 'padi') {
    activeChips.push({
      label: commodity === 'all' ? 'Semua Komoditas' : commodity.toUpperCase(),
      onClear: () => setCommodity('padi'),
    });
  }
  if (districtId) {
    const dName = districts.find((d) => String(d.id) === districtId)?.name ?? `Kec. ${districtId}`;
    activeChips.push({ label: dName, onClear: () => setDistrictId('') });
  }

  const handleReset = () => {
    setYear(String(currentYear));
    setMonth('');
    setSubround('');
    setQuarter('');
    setCommodity('padi');
    setDistrictId('');
  };

  return (
    <div className="sticky top-14 z-20 rounded-xl border border-garis bg-panel shadow-sm backdrop-blur-md transition-all">
      {/* Mobile toggle button */}
      <div className="flex items-center justify-between p-3 lg:hidden">
        <button
          type="button"
          onClick={() => setIsOpenMobile((prev) => !prev)}
          className="inline-flex items-center gap-2 rounded-lg bg-panel2 px-3 py-1.5 text-xs font-bold text-tinta"
        >
          <Filter size={14} className="text-cta" aria-hidden="true" />
          <span>Filter &amp; Parameter</span>
          <span className="rounded-full bg-cta px-1.5 py-0.2 text-[10px] text-ctafg font-bold">
            {activeChips.length}
          </span>
          {isOpenMobile ? <ChevronUp size={14} /> : <ChevronDown size={14} />}
        </button>

        <div className="flex items-center gap-1.5 overflow-x-auto text-xs py-1">
          {activeChips.slice(0, 2).map((chip) => (
            <span
              key={chip.label}
              className="inline-flex shrink-0 items-center gap-1 rounded-full border border-garis bg-panel2 px-2 py-0.5 text-[10px] font-medium text-tinta"
            >
              {chip.label}
            </span>
          ))}
          {activeChips.length > 2 && (
            <span className="text-[10px] text-tinta3 font-medium">+{activeChips.length - 2}</span>
          )}
        </div>
      </div>

      {/* Dropdown controls */}
      <div className={`p-3.5 lg:block ${isOpenMobile ? 'block border-t border-garis' : 'hidden'}`}>
        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
          <label>
            <span className={labelClass}>Tahun</span>
            <select
              className={selectClass}
              value={year}
              onChange={(e) => {
                setYear(e.target.value);
                setMonth('');
                setSubround('');
                setQuarter('');
              }}
            >
              {[currentYear, currentYear - 1, currentYear - 2].map((item) => (
                <option key={item} value={item}>
                  {item}
                </option>
              ))}
            </select>
          </label>

          <label>
            <span className={labelClass}>Bulan</span>
            <select
              className={selectClass}
              value={month}
              onChange={(e) => {
                setMonth(e.target.value);
                setSubround('');
                setQuarter('');
              }}
            >
              <option value="">Semua bulan</option>
              {MONTHS.map(([value, label]) => (
                <option key={value} value={value}>
                  {label}
                </option>
              ))}
            </select>
          </label>

          <label>
            <span className={labelClass}>Subround Ubinan</span>
            <select
              className={selectClass}
              value={subround}
              onChange={(e) => {
                setSubround(e.target.value);
                setMonth('');
                setQuarter('');
              }}
            >
              <option value="">Semua SR</option>
              <option value="1">SR I (Jan–Apr)</option>
              <option value="2">SR II (Mei–Agu)</option>
              <option value="3">SR III (Sep–Des)</option>
            </select>
          </label>

          <label>
            <span className={labelClass}>Triwulan PDRB</span>
            <select
              className={selectClass}
              value={quarter}
              onChange={(e) => {
                setQuarter(e.target.value);
                setMonth('');
                setSubround('');
              }}
            >
              <option value="">Semua Tw</option>
              <option value="1">Tw I</option>
              <option value="2">Tw II</option>
              <option value="3">Tw III</option>
              <option value="4">Tw IV</option>
            </select>
          </label>

          <label>
            <span className={labelClass}>Komoditas</span>
            <select className={selectClass} value={commodity} onChange={(e) => setCommodity(e.target.value)}>
              <option value="padi">Padi (Default KSA)</option>
              <option value="all">Semua komoditas</option>
              {COMMODITIES.map((item) => (
                <option key={item} value={item.toLowerCase()}>
                  {item}
                </option>
              ))}
            </select>
          </label>

          <label>
            <span className={labelClass}>Kecamatan</span>
            <select className={selectClass} value={districtId} onChange={(e) => setDistrictId(e.target.value)}>
              <option value="">Semua kecamatan</option>
              {districts.map((district) => (
                <option key={district.id} value={district.id}>
                  {district.code} — {district.name}
                </option>
              ))}
            </select>
          </label>
        </div>

        {/* Active Chips & Reset Row */}
        <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t border-garis/60 pt-2">
          <div className="flex flex-wrap items-center gap-1.5">
            <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">Filter Aktif:</span>
            {activeChips.map((chip) => (
              <span
                key={chip.label}
                className="inline-flex items-center gap-1 rounded-full border border-garis bg-panel2 px-2.5 py-0.5 text-[11px] font-semibold text-tinta"
              >
                {chip.label}
                <button
                  type="button"
                  onClick={chip.onClear}
                  className="rounded-full p-0.5 text-tinta3 hover:bg-garis hover:text-tinta"
                  title={`Hapus filter ${chip.label}`}
                >
                  <X size={10} aria-hidden="true" />
                </button>
              </span>
            ))}
          </div>

          <button
            type="button"
            onClick={handleReset}
            className="inline-flex items-center gap-1 rounded-md px-2 py-1 text-[11px] font-semibold text-tinta3 hover:bg-panel2 hover:text-tinta"
          >
            <RotateCcw size={11} aria-hidden="true" /> Reset Filter
          </button>
        </div>
      </div>
    </div>
  );
}

import { useState } from 'react';
import { Filter, ChevronDown, ChevronUp, RotateCcw, X } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { SelectField } from '@/components/ui/select-field';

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
  'h-auto min-h-10 w-full rounded-lg border-garis bg-panel2 px-2.5 py-1.5 pr-9 text-xs font-medium text-tinta transition-colors md:text-xs focus:outline-none focus:ring-2 focus:ring-cta focus-visible:ring-cta';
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
    <Card className="sticky top-14 z-20 border-garis bg-panel shadow-sm backdrop-blur-md transition-all">
      {/* Mobile toggle button */}
      <div className="flex items-center justify-between p-3 lg:hidden">
        <Button
          type="button"
          variant="ghost"
          size="sm"
          onClick={() => setIsOpenMobile((prev) => !prev)}
          className="h-auto gap-2 rounded-lg bg-panel2 px-3 py-1.5 text-xs font-bold text-tinta [&_svg]:size-3.5"
        >
          <Filter size={14} className="text-cta" aria-hidden="true" />
          <span>Filter &amp; Parameter</span>
          <span className="rounded-full bg-cta px-1.5 py-0.2 text-[10px] font-bold text-ctafg">
            {activeChips.length}
          </span>
          {isOpenMobile ? <ChevronUp size={14} /> : <ChevronDown size={14} />}
        </Button>

        <div className="flex items-center gap-1.5 overflow-x-auto py-1 text-xs">
          {activeChips.slice(0, 2).map((chip) => (
            <Badge
              key={chip.label}
              variant="outline"
              className="inline-flex shrink-0 items-center gap-1 rounded-full border-garis bg-panel2 px-2 py-0.5 text-[10px] font-medium text-tinta"
            >
              {chip.label}
            </Badge>
          ))}
          {activeChips.length > 2 && (
            <span className="text-[10px] font-medium text-tinta3">+{activeChips.length - 2}</span>
          )}
        </div>
      </div>

      {/* Dropdown controls */}
      <div className={`p-3.5 lg:block ${isOpenMobile ? 'block border-t border-garis' : 'hidden'}`}>
        <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
          <Label>
            <span className={labelClass}>Tahun</span>
            <SelectField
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
            </SelectField>
          </Label>

          <Label>
            <span className={labelClass}>Bulan</span>
            <SelectField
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
            </SelectField>
          </Label>

          <Label>
            <span className={labelClass}>Subround Ubinan</span>
            <SelectField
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
            </SelectField>
          </Label>

          <Label>
            <span className={labelClass}>Triwulan PDRB</span>
            <SelectField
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
            </SelectField>
          </Label>

          <Label>
            <span className={labelClass}>Komoditas</span>
            <SelectField className={selectClass} value={commodity} onChange={(e) => setCommodity(e.target.value)}>
              <option value="padi">Padi (Default KSA)</option>
              <option value="all">Semua komoditas</option>
              {COMMODITIES.map((item) => (
                <option key={item} value={item.toLowerCase()}>
                  {item}
                </option>
              ))}
            </SelectField>
          </Label>

          <Label>
            <span className={labelClass}>Kecamatan</span>
            <SelectField className={selectClass} value={districtId} onChange={(e) => setDistrictId(e.target.value)}>
              <option value="">Semua kecamatan</option>
              {districts.map((district) => (
                <option key={district.id} value={district.id}>
                  {district.code} — {district.name}
                </option>
              ))}
            </SelectField>
          </Label>
        </div>

        {/* Active Chips & Reset Row */}
        <div className="mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t border-garis/60 pt-2">
          <div className="flex flex-wrap items-center gap-1.5">
            <span className="text-[10px] font-bold uppercase tracking-wider text-tinta3">Filter Aktif:</span>
            {activeChips.map((chip) => (
              <Badge
                key={chip.label}
                variant="outline"
                className="items-center gap-1 rounded-full border-garis bg-panel2 px-2.5 py-0.5 text-[11px] font-semibold text-tinta"
              >
                {chip.label}
                <Button
                  type="button"
                  variant="ghost"
                  size="icon-sm"
                  onClick={chip.onClear}
                  title={`Hapus filter ${chip.label}`}
                  className="h-auto w-auto rounded-full p-0.5 text-tinta3 hover:bg-garis hover:text-tinta [&_svg]:size-2.5"
                >
                  <X size={10} aria-hidden="true" />
                </Button>
              </Badge>
            ))}
          </div>

          <Button
            type="button"
            variant="ghost"
            size="sm"
            onClick={handleReset}
            className="h-auto gap-1 rounded-md px-2 py-1 text-[11px] font-semibold text-tinta3 hover:bg-panel2 hover:text-tinta [&_svg]:size-[11px]"
          >
            <RotateCcw size={11} aria-hidden="true" /> Reset Filter
          </Button>
        </div>
      </div>
    </Card>
  );
}

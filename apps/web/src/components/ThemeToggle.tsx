import { Button } from '@/components/ui/button';
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuRadioGroup,
  DropdownMenuRadioItem,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ChevronDown, Leaf, Moon, Sun } from 'lucide-react';
import { useState } from 'react';
import { useTheme, type ThemePreference } from '../lib/theme';

const OPTIONS: Array<{ value: ThemePreference; label: string; Icon: typeof Sun }> = [
  { value: 'sawah', label: 'Tampilan Sekarang (Sawah)', Icon: Leaf },
  { value: 'white', label: 'Putih Bersih (White)', Icon: Sun },
  { value: 'dark', label: 'Gelap (Dark)', Icon: Moon },
];

export function ThemeToggle({ className = '' }: { className?: string }) {
  const { preference, setPreference } = useTheme();
  const [open, setOpen] = useState(false);

  const active = OPTIONS.find((option) => option.value === preference) ?? OPTIONS[0];
  const ActiveIcon = active.Icon;

  return (
    <DropdownMenu open={open} onOpenChange={setOpen}>
      <div className={`relative ${className}`}>
        <DropdownMenuTrigger asChild>
          <Button
            type="button"
            variant="outline"
            aria-haspopup="listbox"
            aria-expanded={open}
            aria-label="Pilih tema tampilan"
            className="inline-flex min-h-11 items-center gap-2 rounded-md border border-garis bg-panel px-3 text-xs font-bold text-tinta2 transition-colors hover:text-tinta"
          >
            <ActiveIcon size={16} aria-hidden="true" />
            <span className="hidden whitespace-nowrap xl:inline">{active.label}</span>
            <ChevronDown size={14} className={`transition-transform ${open ? 'rotate-180' : ''}`} aria-hidden="true" />
          </Button>
        </DropdownMenuTrigger>
        <DropdownMenuContent
          align="end"
          className="min-w-[220px] rounded-md border border-garis bg-panel p-1.5 shadow-pop"
        >
          <DropdownMenuRadioGroup
            value={preference}
            onValueChange={(value) => setPreference(value as ThemePreference)}
          >
            {OPTIONS.map(({ value, label, Icon }) => (
              <DropdownMenuRadioItem
                key={value}
                value={value}
                role="option"
                aria-selected={value === preference}
                className="flex items-center gap-2.5 rounded-md px-3 py-2 text-left text-xs font-semibold text-tinta2 focus:bg-panel2 focus:text-tinta data-[state=checked]:bg-cta data-[state=checked]:text-ctafg"
              >
                <Icon size={16} aria-hidden="true" />
                {label}
              </DropdownMenuRadioItem>
            ))}
          </DropdownMenuRadioGroup>
        </DropdownMenuContent>
      </div>
    </DropdownMenu>
  );
}

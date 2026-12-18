import { ChevronRight, KeyRound, Leaf, LogOut, Monitor, Moon, Sun } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { useAuth } from '../lib/auth';
import { useTheme, type ThemePreference } from '../lib/theme';
import { setViewPreference } from './preference';

const THEME_OPTIONS: Array<{ value: ThemePreference; label: string; Icon: typeof Sun }> = [
  { value: 'sawah', label: 'Sawah', Icon: Leaf },
  { value: 'white', label: 'Putih', Icon: Sun },
  { value: 'dark', label: 'Gelap', Icon: Moon },
];

function initials(name: string): string {
  return name
    .split(' ')
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase() ?? '')
    .join('');
}

export function MobileAccountPage() {
  const { user, logout } = useAuth();
  const { preference, setPreference } = useTheme();
  const navigate = useNavigate();

  if (!user) return null;

  const bukaDesktop = () => {
    setViewPreference('desktop');
    navigate('/');
  };

  const keluar = () => {
    logout();
    navigate('/login');
  };

  return (
    <div className="mx-auto w-full max-w-md space-y-4 pb-4">
      <div>
        <h1 className="font-display text-2xl font-bold tracking-tight text-tinta">Akun</h1>
        <p className="mt-0.5 text-xs text-tinta2">Profil, tampilan, dan sesi perangkat ini.</p>
      </div>

      <Card className="p-4">
        <div className="flex items-center gap-3">
          <span
            aria-hidden="true"
            className="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-sawah800 font-display text-lg font-bold text-white"
          >
            {initials(user.name)}
          </span>
          <div className="min-w-0">
            <p className="truncate font-display text-lg font-bold text-tinta">{user.name}</p>
            <p className="truncate text-xs text-tinta2">{user.email}</p>
            <div className="mt-1.5 flex flex-wrap gap-1">
              {user.roles.map((role) => (
                <Badge
                  key={role}
                  variant="outline"
                  className="rounded-full bg-kpi-blue-bg px-2 py-0.5 text-[10px] font-bold capitalize text-kpi-blue-fg"
                >
                  {role}
                </Badge>
              ))}
            </div>
          </div>
        </div>
      </Card>

      <Card className="space-y-3 p-4">
        <h2 className="font-display text-sm font-bold tracking-tight text-tinta">Tampilan</h2>
        <div className="grid grid-cols-3 gap-2" role="radiogroup" aria-label="Pilih mode tampilan">
          {THEME_OPTIONS.map(({ value, label, Icon }) => {
            const active = preference === value;
            return (
              <Button
                key={value}
                role="radio"
                aria-checked={active}
                type="button"
                variant="outline"
                onClick={() => setPreference(value)}
                className={`flex min-h-16 flex-col items-center justify-center gap-1 rounded-md border px-2 py-3 text-xs font-bold transition-colors ${
                  active
                    ? 'border-cta bg-cta text-ctafg hover:bg-sawah800'
                    : 'border-garis bg-panel2 text-tinta2 hover:text-tinta'
                }`}
              >
                <Icon size={19} aria-hidden="true" />
                {label}
              </Button>
            );
          })}
        </div>
      </Card>

      <Card className="space-y-2 p-3">
        <Button
          asChild
          variant="outline"
          className="min-h-11 w-full justify-between border-garis bg-panel2 px-3 text-sm font-semibold text-tinta hover:text-cta"
        >
          <Link to="/akun">
            <span className="inline-flex items-center gap-2">
              <KeyRound size={18} aria-hidden="true" />
              Ganti kata sandi
            </span>
            <ChevronRight size={18} aria-hidden="true" />
          </Link>
        </Button>

        <Button
          type="button"
          variant="outline"
          onClick={bukaDesktop}
          className="min-h-11 w-full justify-start gap-2 border-garis bg-panel2 px-3 text-sm font-semibold text-tinta hover:text-cta"
        >
          <Monitor size={18} aria-hidden="true" />
          Buka versi desktop
        </Button>

        <Button
          type="button"
          variant="outline"
          onClick={keluar}
          className="min-h-11 w-full justify-start gap-2 border-chip-ditolak-fg/40 px-3 text-sm font-bold text-chip-ditolak-fg hover:bg-chip-ditolak-bg/30"
        >
          <LogOut size={18} aria-hidden="true" />
          Keluar
        </Button>
      </Card>

      <p className="text-center text-[11px] text-tinta3">JAGAPADI v3.0.0 · Tampilan Lapangan</p>
    </div>
  );
}

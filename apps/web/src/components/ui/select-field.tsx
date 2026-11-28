import * as React from 'react';

import { cn } from '@/lib/utils';
import {
  Select,
  SelectContent,
  SelectGroup,
  SelectItem,
  SelectLabel,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select';

/**
 * SelectField — dropdown shadcn/ui (Radix Select) dengan API yang SAMA seperti `<select>` native:
 *   <SelectField id="x" value={state} onChange={(e) => setState(e.target.value)}>
 *     <option value="">Semua</option>
 *     <option value="a">A</option>
 *   </SelectField>
 * Tujuannya: migrasi tampilan tanpa mengubah satu pun handler/logika pemanggil.
 * - `onChange` menerima objek mirip ChangeEvent dengan `target.value` / `currentTarget.value` (string).
 * - Opsi `value=""` didukung (Radix tidak mengizinkan item bernilai kosong, jadi dipetakan ke sentinel).
 * - `<optgroup label>` dipetakan ke SelectGroup + SelectLabel; `disabled` per opsi didukung.
 */

const EMPTY = '__kosong__';

interface Opt {
  value: string;
  label: React.ReactNode;
  disabled?: boolean;
}
interface Group {
  label?: React.ReactNode;
  options: Opt[];
}

type OptionEl = React.ReactElement<React.OptionHTMLAttributes<HTMLOptionElement>>;
type GroupEl = React.ReactElement<React.OptgroupHTMLAttributes<HTMLOptGroupElement>>;

function textOf(node: React.ReactNode): string {
  if (node == null || typeof node === 'boolean') return '';
  if (typeof node === 'string' || typeof node === 'number') return String(node);
  if (Array.isArray(node)) return node.map(textOf).join('');
  if (React.isValidElement<{ children?: React.ReactNode }>(node)) return textOf(node.props.children);
  return '';
}

function flatten(children: React.ReactNode): React.ReactElement[] {
  const out: React.ReactElement[] = [];
  React.Children.toArray(children).forEach((child) => {
    if (!React.isValidElement<{ children?: React.ReactNode }>(child)) return;
    if (child.type === React.Fragment) out.push(...flatten(child.props.children));
    else out.push(child);
  });
  return out;
}

function toOpt(el: OptionEl): Opt {
  const raw = el.props.value;
  const value = raw === undefined || raw === null ? textOf(el.props.children) : String(raw);
  return { value, label: el.props.children, disabled: el.props.disabled };
}

export function collectOptions(children: React.ReactNode): Group[] {
  const groups: Group[] = [];
  let loose: Group | null = null;
  for (const el of flatten(children)) {
    if (el.type === 'option') {
      if (!loose) {
        loose = { options: [] };
        groups.push(loose);
      }
      loose.options.push(toOpt(el as OptionEl));
    } else if (el.type === 'optgroup') {
      loose = null;
      const g = el as GroupEl;
      groups.push({
        label: g.props.label,
        options: flatten(g.props.children)
          .filter((o) => o.type === 'option')
          .map((o) => toOpt(o as OptionEl)),
      });
    }
  }
  return groups;
}

export interface SelectFieldProps
  extends Omit<React.SelectHTMLAttributes<HTMLSelectElement>, 'onChange' | 'value' | 'defaultValue' | 'multiple' | 'size'> {
  value?: string | number | null;
  defaultValue?: string | number;
  onChange?: (event: React.ChangeEvent<HTMLSelectElement>) => void;
  /** Teks saat belum ada pilihan dan tidak ada opsi bernilai kosong. */
  placeholder?: string;
  /** Kelas tambahan untuk panel daftar opsi. */
  contentClassName?: string;
}

export function SelectField({
  value,
  defaultValue,
  onChange,
  children,
  className,
  contentClassName,
  placeholder,
  disabled,
  required,
  name,
  id,
  onBlur,
  onFocus,
  ...rest
}: SelectFieldProps) {
  const groups = React.useMemo(() => collectOptions(children), [children]);
  const hasEmpty = groups.some((g) => g.options.some((o) => o.value === ''));
  const emptyLabel = groups.flatMap((g) => g.options).find((o) => o.value === '')?.label;

  const toKey = (v: string | number | null | undefined) => {
    if (v === undefined) return undefined;
    const s = v === null ? '' : String(v);
    if (s === '') return hasEmpty ? EMPTY : '';
    return s;
  };

  const handleValueChange = (key: string) => {
    const real = key === EMPTY ? '' : key;
    const target = { value: real, name: name ?? '', id: id ?? '' } as unknown as HTMLSelectElement;
    onChange?.({ target, currentTarget: target, type: 'change' } as unknown as React.ChangeEvent<HTMLSelectElement>);
  };

  // Atribut aria-*/data-*/title diteruskan ke tombol pemicu agar label & test tetap bekerja.
  const triggerProps = rest as unknown as React.ComponentPropsWithoutRef<typeof SelectTrigger>;

  // Pembungkus `relative w-full` meniru tata letak NativeSelect sebelumnya: di baris flex pembungkus
  // inilah yang menyusut, sehingga kelas pemanggil (mis. shrink-0, ml-auto) berperilaku sama.
  return (
    <div className="relative w-full min-w-0">
    <Select
      value={toKey(value)}
      defaultValue={toKey(defaultValue)}
      onValueChange={handleValueChange}
      disabled={disabled}
      required={required}
      name={name}
    >
      <SelectTrigger
        id={id}
        className={cn('h-11 bg-background text-left md:text-sm', className)}
        onBlur={onBlur as unknown as React.FocusEventHandler<HTMLButtonElement>}
        onFocus={onFocus as unknown as React.FocusEventHandler<HTMLButtonElement>}
        {...triggerProps}
      >
        <SelectValue placeholder={placeholder ?? (hasEmpty ? undefined : textOf(emptyLabel) || 'Pilih…')} />
      </SelectTrigger>
      <SelectContent className={cn('max-h-80', contentClassName)}>
        {groups.map((g, gi) => {
          const items = g.options.map((o, oi) => (
            <SelectItem key={`${gi}-${oi}-${o.value}`} value={o.value === '' ? EMPTY : o.value} disabled={o.disabled}>
              {o.label}
            </SelectItem>
          ));
          return g.label !== undefined ? (
            <SelectGroup key={`g-${gi}`}>
              <SelectLabel>{g.label}</SelectLabel>
              {items}
            </SelectGroup>
          ) : (
            <React.Fragment key={`g-${gi}`}>{items}</React.Fragment>
          );
        })}
      </SelectContent>
    </Select>
    </div>
  );
}

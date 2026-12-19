import { describe, expect, it } from 'vitest';
import { render, screen } from '@testing-library/react';
import { collectOptions, SelectField } from '@/components/ui/select-field';

describe('SelectField (adapter shadcn Select berperilaku seperti <select>)', () => {
  it('mengumpulkan opsi, fragment, optgroup, dan nilai kosong', () => {
    const groups = collectOptions(
      <>
        <option value="">Semua</option>
        {[1, 2].map((n) => (
          <option key={n} value={n}>
            Opsi {n}
          </option>
        ))}
        <optgroup label="Grup">
          <option value="x" disabled>
            X
          </option>
        </optgroup>
      </>,
    );
    expect(groups).toHaveLength(2);
    expect(groups[0].options.map((o) => o.value)).toEqual(['', '1', '2']);
    expect(groups[1].options[0]).toMatchObject({ value: 'x', disabled: true });
  });

  it('menampilkan label opsi terpilih termasuk opsi bernilai kosong & angka', () => {
    const { rerender } = render(
      <SelectField id="kec" aria-label="Kecamatan" value="" onChange={() => {}}>
        <option value="">Semua kecamatan</option>
        <option value={7}>Kencong</option>
      </SelectField>,
    );
    expect(screen.getByRole('combobox', { name: 'Kecamatan' })).toHaveProperty('id', 'kec');
    expect(screen.getByRole('combobox').textContent).toContain('Semua kecamatan');
    rerender(
      <SelectField id="kec" aria-label="Kecamatan" value={7} onChange={() => {}}>
        <option value="">Semua kecamatan</option>
        <option value={7}>Kencong</option>
      </SelectField>,
    );
    expect(screen.getByRole('combobox').textContent).toContain('Kencong');
  });
});

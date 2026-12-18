import { afterEach, describe, expect, it, vi } from 'vitest';
import { createOptProposal } from '../lib/api';

function okResponse(data: unknown): Response {
  return new Response(JSON.stringify({ status: 'success', data }), {
    status: 201,
    headers: { 'Content-Type': 'application/json' },
  });
}

describe('createOptProposal — multipart foto wajib', () => {
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });

  it('mengirim FormData berisi photo dan name tanpa header Content-Type', async () => {
    const fetchMock = vi.fn<typeof fetch>(async () => okResponse({ id: 1, name: 'Wereng cokelat' }));
    vi.stubGlobal('fetch', fetchMock);
    const photo = new Blob(['foto-uji'], { type: 'image/webp' });

    await createOptProposal({
      name: 'Wereng cokelat',
      category: 'hama',
      target_crop: 'padi',
      photo,
      photoName: 'foto-opt.webp',
    });

    expect(fetchMock).toHaveBeenCalledTimes(1);
    const [url, init] = fetchMock.mock.calls[0];
    expect(url).toBe('/api/opt-proposals');
    expect(init?.method).toBe('POST');
    expect(init?.body).toBeInstanceOf(FormData);

    const form = init?.body as FormData;
    expect(form.get('name')).toBe('Wereng cokelat');
    expect(form.get('category')).toBe('hama');
    expect(form.get('target_crop')).toBe('padi');
    const sentPhoto = form.get('photo');
    expect(sentPhoto).toBeInstanceOf(File);
    expect((sentPhoto as File).name).toBe('foto-opt.webp');

    const headers = init?.headers as Headers;
    expect(headers.has('Content-Type')).toBe(false);
  });

  it('memakai nama default foto-opt.webp dan melewati field teks kosong/null', async () => {
    const fetchMock = vi.fn<typeof fetch>(async () => okResponse({ id: 2, name: 'Ulat grayak' }));
    vi.stubGlobal('fetch', fetchMock);

    await createOptProposal({
      name: 'Ulat grayak',
      scientific_name: null,
      local_name: '',
      attack_signs: 'Daun berlubang',
      description: null,
      photo: new Blob(['foto-uji'], { type: 'image/webp' }),
    });

    const form = fetchMock.mock.calls[0][1]?.body as FormData;
    expect((form.get('photo') as File).name).toBe('foto-opt.webp');
    expect(form.get('name')).toBe('Ulat grayak');
    expect(form.get('attack_signs')).toBe('Daun berlubang');
    expect(form.get('scientific_name')).toBeNull();
    expect(form.get('local_name')).toBeNull();
    expect(form.get('description')).toBeNull();
  });
});

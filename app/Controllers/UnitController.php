<?php

namespace App\Controllers;

use App\Libraries\UnitService;
use App\Models\UnitModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

class UnitController extends BaseController
{
    public function index(): string
    {
        helper('format');

        $archive = (string) ($this->request->getGet('archive') ?? 'active');

        return view('units/index', [
            'title'   => lang('Catalog.unitsTitle'),
            'units'   => (new UnitService())->list($archive),
            'archive' => $archive,
            'errors'  => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function create(): RedirectResponse
    {
        $actorId = (int) session()->get('auth_user_id');
        $result  = (new UnitService())->create($this->request->getPost(), $actorId);

        if (! $result['ok']) {
            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['name'] ?? 'Gagal menambahkan satuan.');
        }

        return redirect()->to('/units')->with('success', lang('Catalog.unitCreated'));
    }

    public function edit(string $uuid): string
    {
        $unit = (new UnitModel())->findByUuid($uuid);
        if (! is_array($unit)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
        }

        return view('units/edit', [
            'title'  => 'Ubah Satuan',
            'unit'   => $unit,
            'errors' => session()->getFlashdata('errors') ?? [],
        ]);
    }

    public function update(string $uuid): RedirectResponse
    {
        $unit = (new UnitModel())->findByUuid($uuid);
        if (! is_array($unit)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new UnitService())->update((int) $unit['id'], $this->request->getPost(), $actorId);

        if (! $result['ok']) {
            if (($result['errors']['general'] ?? '') === lang('Catalog.unitNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
            }

            return redirect()->back()
                ->withInput()
                ->with('errors', $result['errors'] ?? [])
                ->with('error', $result['errors']['name'] ?? 'Gagal memperbarui satuan.');
        }

        return redirect()->to('/units')->with('success', lang('Catalog.unitUpdated'));
    }

    public function archive(string $uuid): RedirectResponse
    {
        $unit = (new UnitModel())->findByUuid($uuid);
        if (! is_array($unit)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new UnitService())->archive((int) $unit['id'], $actorId);

        if (! $result['ok']) {
            if (($result['error'] ?? '') === lang('Catalog.unitNotFound')) {
                throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
            }

            return redirect()->back()->with('error', $result['error'] ?? 'Gagal mengarsipkan satuan.');
        }

        return redirect()->to('/units')->with('success', lang('Catalog.unitArchived'));
    }

    public function restore(string $uuid): RedirectResponse
    {
        $unit = (new UnitModel())->findByUuid($uuid);
        if (! is_array($unit)) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
        }

        $actorId = (int) session()->get('auth_user_id');
        $result  = (new UnitService())->restore((int) $unit['id'], $actorId);

        if (! $result['ok']) {
            throw PageNotFoundException::forPageNotFound(lang('Catalog.unitNotFound'));
        }

        return redirect()->to('/units')->with('success', lang('Catalog.unitRestored'));
    }
}

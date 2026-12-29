@extends('layouts.app')
@section('content')
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
    @include('layouts.sidebar')
    @include('layouts.header')

    <main id="main-container">
      <div class="content">
        @include('partials.manajemen_pengguna_nav')

        <form action="{{ route('admin.akun') }}" method="GET" class="mb-3">
          <div class="input-group">
            <input type="text" class="form-control" name="search" placeholder="Cari nama atau email akun..." value="{{ request()->input('search') }}">
            <button class="btn btn-primary" type="submit">
              <i class="fa fa-fw fa-search"></i>
            </button>
          </div>
        </form>

        <div class="block block-rounded">
          <div class="block-header block-header-default">
            <h3 class="block-title">Daftar Akun Pengguna (Total: {{ $total_akun ?? 0 }})</h3>
            <div class="block-options d-flex flex-wrap gap-2">
              <form id="bulkHapusAkunForm" action="{{ route('admin.akun.bulk_hapus') }}" method="POST" class="m-0">
                @csrf
                <button type="button" id="bulkHapusAkunBtn" class="btn btn-sm btn-alt-danger btn-touch-sm" disabled>
                  <i class="fa fa-fw fa-trash me-1"></i> Hapus Terpilih
                </button>
              </form>
              <button type="button" class="btn btn-sm btn-alt-primary btn-touch-sm" data-bs-toggle="modal" data-bs-target="#modal-tambah-akun">
                <i class="fa fa-fw fa-plus me-1"></i> Tambah Akun
              </button>
            </div>
          </div>

          <div class="block-content">
            @if ($errors->any())
              <div class="alert alert-danger alert-dismissible fade show" role="alert">
                {{ $errors->first() }}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
              </div>
            @endif

            <div class="table-responsive">
              <table class="table table-bordered table-striped table-vcenter fs-sm">
                <thead>
                  <tr>
                    <th class="text-center" style="width: 40px;"><input type="checkbox" id="selectAllAkun"></th>
                    <th class="text-center" style="width: 60px;">No</th>
                    <th>Nama</th>
                    <th>Email</th>
                    <th>Peran (Role)</th>
                    <th style="width: 110px;">Status</th>
                    <th>Login Terakhir</th>
                    <th class="text-center" style="width: 140px;">Aksi</th>
                  </tr>
                </thead>
                <tbody>
                  @forelse ($akun as $idx => $list_akun)
                    @php
                      $isSelf = (int) $list_akun->id === (int) auth()->id();
                      $isActive = $list_akun->isActiveAccount();
                    @endphp
                    <tr>
                      <td class="text-center">
                        <input type="checkbox" class="chk-akun" value="{{ $list_akun->id }}" {{ $isSelf ? 'disabled' : '' }}>
                      </td>
                      <td class="text-center">{{ $akun->firstItem() + $idx }}</td>
                      <td class="fw-semibold">
                        {{ $list_akun->name }}
                        @if ($isSelf)
                          <span class="badge bg-primary-light text-light ms-1">Anda</span>
                        @endif
                      </td>
                      <td>{{ $list_akun->email }}</td>
                      <td>
                        <span class="badge bg-secondary-light text-dark">
                          {{ optional($list_akun->role)->nama ?? 'Role #' . $list_akun->role_id }}
                        </span>
                      </td>
                      <td>
                        @if ($isActive)
                          <span class="badge bg-success-light text-success">Aktif</span>
                        @else
                          <span class="badge bg-danger-light text-danger">Nonaktif</span>
                        @endif
                      </td>
                      <td class="text-nowrap text-muted">
                        {{ $list_akun->last_login_at ? $list_akun->last_login_at->format('d/m/Y H:i') : '-' }}
                      </td>
                      <td class="text-center text-nowrap">
                        <button type="button" class="btn btn-sm btn-alt-warning me-1" title="Edit" data-bs-toggle="modal" data-bs-target="#modal-edit-akun-{{ $list_akun->id }}">
                          <i class="fa fa-fw fa-pencil"></i>
                        </button>
                        @if (!$isSelf)
                          <button type="button" class="btn btn-sm btn-alt-danger" title="Hapus" onclick="confirmationHapusData('{{ route('admin.hapus_akun', $list_akun->id) }}')">
                            <i class="fa fa-fw fa-trash"></i>
                          </button>
                        @else
                          <button type="button" class="btn btn-sm btn-alt-secondary" disabled title="Tidak dapat menghapus akun sendiri">
                            <i class="fa fa-fw fa-lock"></i>
                          </button>
                        @endif
                      </td>
                    </tr>
                  @empty
                    <tr>
                      <td colspan="8" class="text-center text-muted py-4">Tidak ada akun pengguna yang ditemukan.</td>
                    </tr>
                  @endforelse
                </tbody>
              </table>
            </div>

            <div class="mt-3">
              {{ $akun->links() }}
            </div>
          </div>
        </div>

        {{-- Modal Edit per Akun --}}
        @foreach ($akun as $list_akun)
          @php $isSelfModal = (int) $list_akun->id === (int) auth()->id(); @endphp
          <div class="modal fade" id="modal-edit-akun-{{ $list_akun->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered" role="document">
              <div class="modal-content">
                <form action="{{ route('admin.edit_akun') }}" method="POST">
                  @csrf
                  <input type="hidden" name="id" value="{{ $list_akun->id }}">
                  <div class="block block-rounded block-transparent mb-0">
                    <div class="block-header block-header-default">
                      <h3 class="block-title">Edit Akun: {{ $list_akun->name }}</h3>
                      <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                        <i class="fa fa-fw fa-times"></i>
                      </button>
                    </div>
                    <div class="block-content fs-sm">
                      <div class="mb-3">
                        <label class="form-label">Nama <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="name" value="{{ $list_akun->name }}" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" class="form-control" name="email" value="{{ $list_akun->email }}" required>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Peran (Role)</label>
                        <select name="role" class="form-select" {{ $isSelfModal ? 'disabled' : '' }}>
                          @foreach ($roles as $r)
                            <option value="{{ $r->id }}" {{ (int) $list_akun->role_id === (int) $r->id ? 'selected' : '' }}>{{ $r->nama }}</option>
                          @endforeach
                        </select>
                        @if ($isSelfModal)
                          <input type="hidden" name="role" value="{{ $list_akun->role_id }}">
                          <div class="form-text text-muted">Peran akun sendiri tidak dapat diubah.</div>
                        @endif
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Password Baru <span class="text-muted">(opsional)</span></label>
                        <div class="input-group">
                          <input type="password" class="form-control" name="password" placeholder="Kosongkan jika tidak ingin mengubah password">
                          <button type="button" class="btn btn-alt-secondary toggle-password" aria-label="Tampilkan/Sembunyikan Password">
                            <i class="fa fa-eye"></i>
                          </button>
                        </div>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Konfirmasi Password Baru</label>
                        <div class="input-group">
                          <input type="password" class="form-control" name="password_confirmation" placeholder="Ulangi password baru jika diubah">
                          <button type="button" class="btn btn-alt-secondary toggle-password" aria-label="Tampilkan/Sembunyikan Password">
                            <i class="fa fa-eye"></i>
                          </button>
                        </div>
                      </div>
                      <div class="mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select" {{ $isSelfModal ? 'disabled' : '' }} required>
                          <option value="active" {{ strtolower((string) $list_akun->status) === 'active' ? 'selected' : '' }}>Aktif</option>
                          <option value="inactive" {{ strtolower((string) $list_akun->status) !== 'active' ? 'selected' : '' }}>Tidak Aktif</option>
                        </select>
                        @if ($isSelfModal)
                          <input type="hidden" name="status" value="active">
                          <div class="form-text text-muted">Status akun sendiri tidak dapat dinonaktifkan.</div>
                        @endif
                      </div>
                    </div>
                    <div class="block-content block-content-full text-end bg-body">
                      <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                      <button type="submit" class="btn btn-sm btn-primary">Simpan Perubahan</button>
                    </div>
                  </div>
                </form>
              </div>
            </div>
          </div>
        @endforeach

        {{-- Modal Tambah Akun --}}
        <div class="modal fade" id="modal-tambah-akun" tabindex="-1" aria-hidden="true">
          <div class="modal-dialog modal-dialog-centered" role="document">
            <div class="modal-content">
              <form action="{{ route('admin.simpan_akun') }}" method="POST">
                @csrf
                <div class="block block-rounded block-transparent mb-0">
                  <div class="block-header block-header-default">
                    <h3 class="block-title">Tambah Akun Baru</h3>
                    <button type="button" class="btn-block-option" data-bs-dismiss="modal" aria-label="Close">
                      <i class="fa fa-fw fa-times"></i>
                    </button>
                  </div>
                  <div class="block-content fs-sm">
                    <div class="mb-3">
                      <label class="form-label">Nama <span class="text-danger">*</span></label>
                      <input type="text" class="form-control" name="name" value="{{ old('name') }}" placeholder="Masukkan nama..." required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Email <span class="text-danger">*</span></label>
                      <input type="email" class="form-control" name="email" value="{{ old('email') }}" placeholder="Masukkan email..." required>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Peran (Role) <span class="text-danger">*</span></label>
                      <select name="role" class="form-select" required>
                        <option value="" selected disabled>Pilih Role</option>
                        @foreach ($roles as $r)
                          <option value="{{ $r->id }}" {{ (string) old('role') === (string) $r->id ? 'selected' : '' }}>{{ $r->nama }}</option>
                        @endforeach
                      </select>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Password <span class="text-danger">*</span></label>
                      <div class="input-group">
                        <input type="password" class="form-control" id="password_tambah" name="password" placeholder="Minimal 6 karakter" required>
                        <button type="button" class="btn btn-alt-secondary toggle-password" aria-label="Tampilkan/Sembunyikan Password">
                          <i class="fa fa-eye"></i>
                        </button>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Konfirmasi Password <span class="text-danger">*</span></label>
                      <div class="input-group">
                        <input type="password" class="form-control" id="password_confirmation_tambah" name="password_confirmation" placeholder="Ulangi password" required>
                        <button type="button" class="btn btn-alt-secondary toggle-password" aria-label="Tampilkan/Sembunyikan Password">
                          <i class="fa fa-eye"></i>
                        </button>
                      </div>
                    </div>
                    <div class="mb-3">
                      <label class="form-label">Status <span class="text-danger">*</span></label>
                      <select name="status" class="form-select" required>
                        <option value="active" selected>Aktif</option>
                        <option value="inactive">Tidak Aktif</option>
                      </select>
                    </div>
                  </div>
                  <div class="block-content block-content-full text-end bg-body">
                    <button type="button" class="btn btn-sm btn-alt-secondary me-1" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-sm btn-primary">Tambah Akun</button>
                  </div>
                </div>
              </form>
            </div>
          </div>
        </div>

      </div>
    </main>
    @include('layouts.footer')
</div>

@push('scripts')
<script>
  document.addEventListener('click', function (e) {
    const btn = e.target.closest('.toggle-password');
    if (!btn) return;
    const input = btn.closest('.input-group')?.querySelector('input');
    const icon = btn.querySelector('i');
    if (!input) return;
    const isPassword = input.type === 'password';
    input.type = isPassword ? 'text' : 'password';
    if (icon) {
      icon.classList.toggle('fa-eye', !isPassword);
      icon.classList.toggle('fa-eye-slash', isPassword);
    }
  });

  function confirmationHapusData(url) {
    Swal.fire({
      title: 'Apakah Anda Yakin?',
      text: 'Akun yang dipilih akan dihapus dari sistem!',
      icon: 'warning',
      showCancelButton: true,
      confirmButtonColor: '#B22222',
      cancelButtonColor: '#A9A9A9',
      confirmButtonText: 'Ya, Hapus',
      cancelButtonText: 'Batal'
    }).then((result) => {
      if (result.isConfirmed) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = url;
        form.innerHTML = '<input type="hidden" name="_token" value="{{ csrf_token() }}"><input type="hidden" name="_method" value="DELETE">';
        document.body.appendChild(form);
        form.submit();
      }
    });
  }

  (function () {
    const selectAll = document.getElementById('selectAllAkun');
    const btn = document.getElementById('bulkHapusAkunBtn');
    const form = document.getElementById('bulkHapusAkunForm');
    if (!btn || !form) return;

    const getChecked = () => Array.from(document.querySelectorAll('.chk-akun:checked')).map(c => c.value);
    const syncBtn = () => { btn.disabled = getChecked().length === 0; };

    selectAll?.addEventListener('change', () => {
      document.querySelectorAll('.chk-akun:not(:disabled)').forEach(c => c.checked = selectAll.checked);
      syncBtn();
    });
    document.querySelectorAll('.chk-akun').forEach(c => c.addEventListener('change', syncBtn));

    btn.addEventListener('click', () => {
      const ids = getChecked();
      if (ids.length === 0) return;
      Swal.fire({
        title: 'Hapus Massal Akun?',
        text: `Anda akan menghapus ${ids.length} akun pengguna terpilih. Lanjutkan?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#B22222',
        cancelButtonColor: '#A9A9A9',
        confirmButtonText: 'Ya, Hapus',
        cancelButtonText: 'Batal'
      }).then((result) => {
        if (!result.isConfirmed) return;
        form.querySelectorAll('input[name="selected[]"]').forEach(el => el.remove());
        ids.forEach(id => {
          const i = document.createElement('input');
          i.type = 'hidden'; i.name = 'selected[]'; i.value = id;
          form.appendChild(i);
        });
        form.submit();
      });
    });
  })();
</script>
@endpush
@endsection

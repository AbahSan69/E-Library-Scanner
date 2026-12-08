@extends('layouts.app')
@section('content')
<div id="page-container" class="sidebar-o sidebar-dark enable-page-overlay side-scroll page-header-fixed main-content-narrow side-trans-enabled">
  @include('layouts.sidebar')
  @include('layouts.header')

  <main id="main-container">
    <div class="content">
      @include('partials.manajemen_pengguna_nav')

      <div class="block block-rounded mb-3">
        <div class="block-header block-header-default">
          <h3 class="block-title">Filter Log Aktivitas</h3>
        </div>
        <div class="block-content block-content-full">
          <form method="GET" action="{{ route('admin.logs.index') }}" class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
              <label class="form-label fs-xs fw-semibold mb-1">Kata Kunci</label>
              <input type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm" placeholder="Deskripsi atau aksi...">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs fw-semibold mb-1">Pelaku (User)</label>
              <select name="user_id" class="form-select form-select-sm">
                <option value="">Semua User</option>
                @foreach ($users as $u)
                  <option value="{{ $u->id }}" {{ (string) request('user_id') === (string) $u->id ? 'selected' : '' }}>{{ $u->name }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs fw-semibold mb-1">Jenis Aksi</label>
              <select name="action" class="form-select form-select-sm">
                <option value="">Semua Aksi</option>
                @foreach ($actions as $act)
                  <option value="{{ $act }}" {{ request('action') === $act ? 'selected' : '' }}>{{ $act }}</option>
                @endforeach
              </select>
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs fw-semibold mb-1">Dari Tanggal</label>
              <input type="date" name="start_date" value="{{ request('start_date') }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
              <label class="form-label fs-xs fw-semibold mb-1">Sampai Tanggal</label>
              <input type="date" name="end_date" value="{{ request('end_date') }}" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-1 d-grid">
              <button type="submit" class="btn btn-sm btn-primary"><i class="fa fa-filter"></i></button>
            </div>
          </form>
        </div>
      </div>

      <div class="block block-rounded">
        <div class="block-header block-header-default">
          <h3 class="block-title">Riwayat Log Aktivitas ({{ $logs->total() }})</h3>
        </div>
        <div class="block-content block-content-full">
          <div class="table-responsive">
            <table class="table table-bordered table-striped table-vcenter fs-sm mb-0">
              <thead>
                <tr>
                  <th>Waktu</th>
                  <th>Pelaku</th>
                  <th>Aksi</th>
                  <th>Deskripsi</th>
                  <th>IP</th>
                  <th class="text-center">Detail</th>
                </tr>
              </thead>
              <tbody>
                @forelse ($logs as $log)
                  <tr>
                    <td class="text-nowrap">{{ $log->created_at ? $log->created_at->format('d/m/Y H:i:s') : '-' }}</td>
                    <td class="fw-semibold">{{ optional($log->user)->name ?? 'Sistem' }}</td>
                    <td><code>{{ $log->action }}</code></td>
                    <td>{{ $log->description ?: '-' }}</td>
                    <td class="text-nowrap text-muted">{{ $log->ip_address ?: '-' }}</td>
                    <td class="text-center">
                      @if ($log->before_summary || $log->after_summary)
                        <button type="button" class="btn btn-sm btn-alt-info" data-bs-toggle="modal" data-bs-target="#logModal{{ $log->id }}">
                          <i class="fa fa-eye"></i>
                        </button>
                      @else
                        <span class="text-muted">-</span>
                      @endif
                    </td>
                  </tr>
                @empty
                  <tr>
                    <td colspan="6" class="text-center text-muted py-4">Belum ada catatan aktivitas yang sesuai filter.</td>
                  </tr>
                @endforelse
              </tbody>
            </table>
          </div>
          <div class="mt-3">
            {{ $logs->links() }}
          </div>
        </div>
      </div>

      @foreach ($logs as $log)
        @if ($log->before_summary || $log->after_summary)
          <div class="modal fade" id="logModal{{ $log->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-lg modal-dialog-centered">
              <div class="modal-content">
                <div class="modal-header">
                  <h5 class="modal-title">Detail Perubahan: <code>{{ $log->action }}</code></h5>
                  <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body fs-sm">
                  @if ($log->before_summary)
                    <div class="mb-3">
                      <strong>Sebelum:</strong>
                      <pre class="bg-light p-2 rounded mt-1 mb-0">{{ json_encode($log->before_summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                  @endif
                  @if ($log->after_summary)
                    <div>
                      <strong>Sesudah:</strong>
                      <pre class="bg-light p-2 rounded mt-1 mb-0">{{ json_encode($log->after_summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) }}</pre>
                    </div>
                  @endif
                </div>
              </div>
            </div>
          </div>
        @endif
      @endforeach
    </div>
  </main>
  @include('layouts.footer')
</div>
@endsection

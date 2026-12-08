<div class="bg-white border rounded-4 shadow-sm p-2 mb-3 d-flex flex-wrap gap-2 align-items-center">
  <a href="{{ route('admin.akun') }}"
     class="btn btn-sm btn-touch-sm {{ request()->routeIs('admin.akun*') ? 'btn-primary' : 'btn-alt-secondary' }}">
    <i class="fa fa-users-cog me-1"></i> Akun Pengguna
  </a>
  <a href="{{ route('admin.roles.index') }}"
     class="btn btn-sm btn-touch-sm {{ request()->routeIs('admin.roles*') ? 'btn-primary' : 'btn-alt-secondary' }}">
    <i class="fa fa-user-shield me-1"></i> Peran &amp; Izin
  </a>
  <a href="{{ route('admin.logs.index') }}"
     class="btn btn-sm btn-touch-sm {{ request()->routeIs('admin.logs*') ? 'btn-primary' : 'btn-alt-secondary' }}">
    <i class="fa fa-history me-1"></i> Log Aktivitas
  </a>
</div>

<footer id="page-footer" class="bg-body-light">
  <div class="content py-3">
    <div class="row fs-sm">
      <div class="col-sm-6 order-sm-1 py-1 text-center text-sm-start">
        <span class="fw-semibold">{{ app(\App\Services\LibrarySettingService::class)->get('school_name', 'E-Library') }}</span> &copy; {{ date('Y') }}
      </div>
    </div>
  </div>
</footer>

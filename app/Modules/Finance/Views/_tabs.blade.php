<x-module-tabs module="Finance" />
@if($errors->any())<div class="alert alert-error mb-4 text-sm" role="alert"><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif

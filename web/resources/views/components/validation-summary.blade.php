@if($errors->any())
<div class="validation-summary" role="alert" tabindex="-1" data-validation-summary><strong>Please check these details</strong><p>Please check the following and try again.</p><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@if(request()->routeIs('supplier.application.edit','supplier.products.create','supplier.products.edit'))<p>For your privacy, selected files must be attached again after a failed submission.</p>@endif</div>
@endif

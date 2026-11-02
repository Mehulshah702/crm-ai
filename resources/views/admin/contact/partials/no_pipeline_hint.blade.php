{{-- Under an "Also create a Lead" switch that is disabled because the user
     has no pipeline to put leads in — every new company starts with none, so
     the switch stays visible and says what unlocks it instead of vanishing. --}}
<div class="form-text small mt-1">
    There's no pipeline you can add leads to yet.
    @can('pipeline.create')
        <a href="{{ route('admin.pipelines.index') }}">Create a pipeline</a> first, then this switch turns on.
    @else
        Ask your admin to create one, or to add you to an existing pipeline.
    @endcan
</div>

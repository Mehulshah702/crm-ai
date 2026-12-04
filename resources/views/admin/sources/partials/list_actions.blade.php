<div class="d-flex align-items-center justify-content-end gap-2" style="padding-right:0.3rem;">
    <a href="{{ route('admin.contact.edit', $contact->id) }}"
        class="btn btn-white btn-sm btn-shadow btn-icon waves-effect"
        title="Edit Contact">
        <i class="fi fi-rr-pencil"></i>
    </a>
    <form action="{{ route('admin.contact.destroy', $contact->id) }}" method="POST" class="d-inline delete-form">
        @csrf
        @method('DELETE')
        <button type="submit"
            class="btn btn-white btn-sm btn-shadow btn-icon waves-effect text-danger"
            title="Delete Contact">
            <i class="fi fi-rr-trash"></i>
        </button>
    </form>
</div>

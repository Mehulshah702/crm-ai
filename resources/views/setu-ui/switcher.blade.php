{{-- UI Style picker. Opened from the profile menu ("UI Style"). Included once in admin layouts. --}}
@php($sui = ['style' => \App\SetuUi\UiStyle::style(), 'board' => \App\SetuUi\UiStyle::board()])
<div class="modal fade" id="setuUiModal" tabindex="-1" aria-labelledby="setuUiModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="setuUiModalTitle"><i class="fi fi-rr-palette me-1"></i> UI Style</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="sui-label">Style</div>
                <div class="sui-styles">
                    @foreach (\App\SetuUi\UiStyle::STYLES as $key => $s)
                        <label class="sui-style-card {{ $sui['style'] === $key ? 'is-selected' : '' }}">
                            <input type="radio" name="sui_style" value="{{ $key }}" {{ $sui['style'] === $key ? 'checked' : '' }}>
                            <span class="sui-preview sui-preview-{{ $key }}" aria-hidden="true">
                                <span class="sui-pv-rail"><i></i><i></i><i></i><i></i></span>
                                <span class="sui-pv-main">
                                    <span class="sui-pv-top"></span>
                                    <span class="sui-pv-cols">
                                        <span class="sui-pv-col"><b></b><em></em><em></em></span>
                                        <span class="sui-pv-col"><b></b><em></em></span>
                                        <span class="sui-pv-col"><b></b><em></em><em></em></span>
                                    </span>
                                </span>
                            </span>
                            <span class="sui-style-name">{{ $s['label'] }}</span>
                            <span class="sui-style-desc">{{ $s['desc'] }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="sui-label mt-3">Pipeline board background</div>
                <div class="sui-boards">
                    @foreach (\App\SetuUi\UiStyle::BOARDS as $key => $label)
                        <label class="sui-board {{ $sui['board'] === $key ? 'is-selected' : '' }}" title="{{ $label }}">
                            <input type="radio" name="sui_board" value="{{ $key }}" {{ $sui['board'] === $key ? 'checked' : '' }}>
                            <span class="sui-board-swatch sui-board-{{ $key }}"></span>
                            <span class="sui-board-name">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>

                <div class="sui-hint mt-3">Light / dark mode still works in every style — use the sun/moon switch in the top bar.</div>

                @if (\App\SetuUi\UiStyle::isOwner())
                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" id="suiTeamDefault">
                        <label class="form-check-label" for="suiTeamDefault">Also make this the default for my whole team</label>
                    </div>
                @endif
            </div>
            <div class="modal-footer">
                <span class="me-auto small text-muted" id="suiStatus"></span>
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" id="suiSave">Save</button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    const modal = document.getElementById('setuUiModal');
    if (!modal) return;
    const root = document.documentElement;
    const saved = { style: root.getAttribute('data-ui-style'), board: root.getAttribute('data-ui-board') };
    const pick = (name) => (modal.querySelector(`input[name="${name}"]:checked`) || {}).value;

    // Live preview while choosing; Cancel puts the saved look back.
    modal.addEventListener('change', (e) => {
        if (e.target.name === 'sui_style') root.setAttribute('data-ui-style', e.target.value);
        if (e.target.name === 'sui_board') root.setAttribute('data-ui-board', e.target.value);
        modal.querySelectorAll('.sui-style-card, .sui-board').forEach((l) => l.classList.toggle('is-selected', l.querySelector('input').checked));
    });
    modal.addEventListener('hidden.bs.modal', () => {
        root.setAttribute('data-ui-style', saved.style);
        root.setAttribute('data-ui-board', saved.board);
        modal.querySelectorAll('input[name=sui_style]').forEach((i) => { i.checked = i.value === saved.style; });
        modal.querySelectorAll('input[name=sui_board]').forEach((i) => { i.checked = i.value === saved.board; });
        modal.querySelectorAll('.sui-style-card, .sui-board').forEach((l) => l.classList.toggle('is-selected', l.querySelector('input').checked));
    });

    document.getElementById('suiSave').addEventListener('click', async () => {
        const btn = document.getElementById('suiSave');
        const status = document.getElementById('suiStatus');
        const team = document.getElementById('suiTeamDefault');
        btn.disabled = true; status.textContent = 'Saving…';
        try {
            const res = await fetch(@json(route('setu-ui.update')), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json', Accept: 'application/json',
                    'X-CSRF-TOKEN': (document.querySelector('meta[name="csrf-token"]') || {}).content || '',
                },
                body: JSON.stringify({ style: pick('sui_style'), board: pick('sui_board'), team_default: !!(team && team.checked) }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) throw new Error(data.message || 'Could not save');
            saved.style = data.style; saved.board = data.board;
            status.textContent = data.team_updated ? `Saved — applied to ${data.team_updated} team member(s).` : 'Saved.';
            setTimeout(() => window.bootstrap && bootstrap.Modal.getOrCreateInstance(modal).hide(), 500);
        } catch (err) {
            status.textContent = err.message;
        } finally {
            btn.disabled = false;
        }
    });
})();
</script>

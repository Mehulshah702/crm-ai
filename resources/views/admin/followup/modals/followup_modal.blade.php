{{-- Movable & Minimizable Popup --}}
<div id="followupPopup" class="movable-popup">
    <div class="popup-header" id="popupHeader">
        <h6 class="popup-title" id="popupTitle">Followup List</h6>
        <div class="popup-actions">
            <button class="popup-btn" id="btnMinimizePopup" title="Minimize"><i class="fi fi-rr-minus-small"></i></button>
            <button class="popup-btn" id="btnClosePopup" title="Close"><i class="fi fi-rr-cross-small"></i></button>
        </div>
    </div>
    <div class="popup-body" id="popupBody">
        <div class="text-center p-4" id="popupLoading" style="display: none;">
            <div class="spinner-border text-primary spinner-border-sm" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
            <p class="mt-2 mb-0" style="font-size: 0.8rem;">Fetching followups...</p>
        </div>
        <div id="popupContent">
            <!-- Dynamic content will be injected here -->
        </div>
    </div>
</div>

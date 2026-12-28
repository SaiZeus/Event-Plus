{{-- T-shirt measurements. Lives inside #tshirt_inventory_wrapper, so it shows only when T-shirts are on. --}}
@php
    $unit = old('tshirt_size_unit', $chart['unit'] ?? 'in');
    $measurements = old('tshirt_measurements', $chart['sizes'] ?? []);
@endphp

<style>
.sc-box { margin-top: 18px; }
.sc-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 8px; }
.sc-scroll { overflow-x: auto; }
.sc-table { width: 100%; border-collapse: collapse; }
.sc-table th, .sc-table td { padding: 6px 8px; text-align: left; }
.sc-table input { min-width: 90px; }
</style>

<div class="sc-box">
    <div class="sc-head">
        <span class="ce-label" style="margin:0;">Size measurements (optional)</span>
        <label>Unit
            <select name="tshirt_size_unit" class="ce-input" style="width:auto;display:inline-block;">
                <option value="in" {{ $unit === 'in' ? 'selected' : '' }}>Inches</option>
                <option value="cm" {{ $unit === 'cm' ? 'selected' : '' }}>Centimetres</option>
            </select>
        </label>
    </div>
    <p class="ce-help">Type the numbers in the unit above. Buyers can switch between inches and cm.</p>
    <div class="sc-scroll">
        <table class="sc-table">
            <thead><tr><th>Size</th><th>Length</th><th>Chest</th><th>Shoulder</th></tr></thead>
            <tbody id="sc_rows"></tbody>
        </table>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const grid = document.getElementById('tshirt_sizes_grid');
    const body = document.getElementById('sc_rows');
    const values = {!! \Illuminate\Support\Js::from((object) $measurements) !!};

    function render() {
        // Remember what was typed before redrawing.
        body.querySelectorAll('input').forEach(function (input) {
            values[input.dataset.size] = values[input.dataset.size] || {};
            values[input.dataset.size][input.dataset.part] = input.value;
        });
        body.replaceChildren();

        grid.querySelectorAll('input[name="tshirt_sizes[]"]:checked').forEach(function (box) {
            const row = body.insertRow();
            row.insertCell().textContent = box.value;

            ['length', 'chest', 'shoulder'].forEach(function (part) {
                const input = document.createElement('input');
                input.type = 'number';
                input.min = '0';
                input.step = 'any';
                input.className = 'ce-input';
                input.name = 'tshirt_measurements[' + box.value + '][' + part + ']';
                input.dataset.size = box.value;
                input.dataset.part = part;
                input.setAttribute('aria-label', box.value + ' ' + part);
                input.value = (values[box.value] || {})[part] ?? '';
                row.insertCell().appendChild(input);
            });
        });
    }

    grid.addEventListener('change', render);
    new MutationObserver(render).observe(grid, { childList: true }); // custom sizes
    render();
});
</script>
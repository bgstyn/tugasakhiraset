<label for="specification" class="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-2">Spesifikasi Detail</label>
<textarea id="specification" name="specification" maxlength="{{ \App\Support\AssetForm::SPECIFICATION_LIMIT }}" aria-describedby="specification-limit" rows="3"
    class="w-full px-4 py-3 bg-slate-950 border border-slate-800 rounded-xl focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 text-white placeholder-slate-500 outline-none transition"
    placeholder="Contoh: Intel Core i5, RAM 16GB, SSD 512GB">{{ old('specification', $asset->specification ?? '') }}</textarea>
<small id="specification-limit" class="block text-right text-slate-400">
    <span data-specification-count>0</span> / {{ \App\Support\AssetForm::SPECIFICATION_LIMIT }} karakter
</small>

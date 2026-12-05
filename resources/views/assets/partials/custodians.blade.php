<datalist id="asset-custodians">
    @foreach($custodians as $custodian)
        <option value="{{ $custodian }}"></option>
    @endforeach
</datalist>

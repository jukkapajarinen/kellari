@use('App\Support\Version')
<footer class="dim small num text-center pb-6">{{ implode(' · ', array_filter([trim(config('app.name').' '.Version::commit()), Version::os()])) }}</footer>

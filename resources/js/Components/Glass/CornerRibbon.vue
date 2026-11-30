<template>
    <!-- Diagonal top-right ribbon. A fixed-size clip box plus a wide, centred band keeps
         long labels (e.g. "EN ÇOK TERCİH EDİLEN") fully visible inside the corner. -->
    <div class="absolute top-0 right-0 w-36 h-36 overflow-hidden pointer-events-none">
        <div
            class="absolute top-[45px] -right-[54px] w-[220px] rotate-45 bg-indigo-600 text-white text-center text-[10px] font-extrabold uppercase tracking-wide py-1 shadow-lg whitespace-nowrap"
        >
            <slot />
        </div>
    </div>
</template>

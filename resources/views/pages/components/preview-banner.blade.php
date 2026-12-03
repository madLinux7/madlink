<style>
    .madlink-preview-banner {
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        z-index: 200;
        background: rgba(230, 57, 70, 0.95);
        color: #fff;
        text-align: center;
        padding: 8px 16px;
        font-size: 14px;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .madlink-preview-close {
        background: none;
        border: none;
        color: #fff;
        cursor: pointer;
        font-size: 18px;
        padding: 0 4px;
    }
</style>
<div class="madlink-preview-banner" x-data="{ show: true }" x-show="show">
    <span>Preview Mode — changes are not tracked</span>
    <button class="madlink-preview-close" @click="show = false" aria-label="Close preview banner">&times;</button>
</div>
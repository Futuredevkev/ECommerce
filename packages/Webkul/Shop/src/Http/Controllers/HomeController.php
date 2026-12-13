<?php

namespace Webkul\Shop\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Http\Middleware\SecureHeaders;
use Webkul\ImageCache\TemplateRegistry;
use Webkul\Shop\Http\Middleware\PreviewChannel;
use Webkul\Shop\Http\Middleware\PreviewImageTheme;
use Webkul\Shop\Http\Middleware\PreviewStorefrontPage;
use Webkul\Shop\Http\Requests\ContactRequest;
use Webkul\Shop\Http\Resources\CategoryTreeResource;
use Webkul\Shop\Mail\ContactUs;
use Webkul\Theme\Repositories\SectionRepository;
use Webkul\Theme\Sections\Brand;
use Webkul\Theme\ThemeCatalog;

class HomeController extends Controller
{
    /**
     * Using const variable for status.
     */
    public const STATUS = 1;

    /**
     * Create a new controller instance.
     */
    public function __construct(
        protected SectionRepository $sectionRepository,
        protected CategoryRepository $categoryRepository
    ) {}

    /**
     * Loads the home page for the storefront.
     *
     * @return View
     */
    public function index()
    {
        $sections = $this->sectionRepository->getRenderable(
            core()->getCurrentChannel()->id,
            core()->getCurrentChannel()->theme
        );

        $categories = $this->categoryRepository->getVisibleCategoryTree(core()->getCurrentChannel()->root_category_id);

        $categories = CategoryTreeResource::collection($categories);

        return view('shop::home.index', compact('sections', 'categories'));
    }

    /**
     * Render the previewed channel's home page in the requested theme from unpublished section edits, with every
     * image cut as that theme cuts it, for the appearance area.
     *
     * @return View
     */
    public function preview()
    {
        abort_unless(bouncer()->hasPermission('appearance.sections'), 403);

        $channel = core()->getCurrentChannel();

        $themeCode = $this->previewedTheme($channel->theme);

        request()->attributes->set(SecureHeaders::FRAMABLE, true);

        request()->attributes->set(SectionRepository::PREVIEWING, true);

        request()->attributes->set(TemplateRegistry::PINNED_THEME, $themeCode);

        $previewed = clone $channel;

        $previewed->theme = $themeCode;

        core()->setCurrentChannel($previewed);

        themes()->set($themeCode);

        $sections = $this->sectionRepository->getDraftedForPreview(
            $channel->id,
            $themeCode,
            app()->getLocale()
        );

        if (request()->has('template')) {
            $sections = app(PreviewStorefrontPage::class)->previewTemplate(request(), $themeCode);
        }

        $categories = CategoryTreeResource::collection(
            $this->categoryRepository->getVisibleCategoryTree($channel->root_category_id)
        );

        return view('shop::home.index', compact('sections', 'categories') + [
            'preview' => true,
            'previewTheme' => app(ThemeCatalog::class)->find($themeCode)['name'] ?? $themeCode,
            'catalogQuery' => [
                PreviewImageTheme::PARAMETER => $themeCode,
                PreviewChannel::PARAMETER => $channel->code,
                PreviewChannel::LOCALE_PARAMETER => app()->getLocale(),
            ],
        ]);
    }

    /**
     * Answer the request as not found.
     */
    public function notFound(): never
    {
        abort(404);
    }

    /**
     * Render the not-found design in an authorized appearance preview.
     */
    public function previewNotFound(): Response
    {
        abort_unless(request()->attributes->get(PreviewStorefrontPage::class), 404);

        return response()->view('shop::errors.404', [], 404);
    }

    /**
     * Render maintenance design without enabling maintenance for the channel.
     */
    public function previewMaintenance(): Response
    {
        abort_unless(request()->attributes->get(PreviewStorefrontPage::class), 404);

        return response()->view('shop::errors.503', [], 503);
    }

    /**
     * Preview the selected email's commercial fields around sample content without sending a message.
     */
    public function previewEmail(string $emailTemplate, Brand $brand): View
    {
        abort_unless(request()->attributes->get(PreviewStorefrontPage::class), 404);
        abort_unless(isset(Brand::MAIL_TEMPLATES[$emailTemplate]), 404);

        $options = $brand->current() ?: $brand->sanitize([]);

        return view('shop::emails.appearance-preview', [
            'mailTemplate' => $emailTemplate,
            'mailPreviewOptions' => $options,
            'mailPreviewSubject' => ($options['mail_templates'][$emailTemplate]['subject'] ?? '') ?: trans(Brand::MAIL_TEMPLATES[$emailTemplate]),
        ]);
    }

    /**
     * Display the contact us page.
     *
     * @return View
     */
    public function contactUs()
    {
        return view('shop::home.contact-us');
    }

    /**
     * Send the contact us mail.
     *
     * @return RedirectResponse
     */
    public function sendContactUsMail(ContactRequest $contactRequest)
    {
        try {
            Mail::queue(new ContactUs($contactRequest->only([
                'name',
                'email',
                'contact',
                'message',
            ])));

            session()->flash('success', trans('shop::app.home.thanks-for-contact'));
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());

            report($e);
        }

        return back();
    }

    /**
     * The theme to preview, which has to be installed when named, otherwise the one the channel runs.
     */
    protected function previewedTheme(?string $channelTheme): string
    {
        $requested = request('theme');

        if (filled($requested)) {
            abort_unless(
                is_string($requested)
                && app(ThemeCatalog::class)->isInstalled($requested),
                404
            );

            return $requested;
        }

        if (
            $channelTheme
            && app(ThemeCatalog::class)->isInstalled($channelTheme)
        ) {
            return $channelTheme;
        }

        return config('themes.shop-default');
    }
}

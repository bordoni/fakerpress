import { __, sprintf } from '@wordpress/i18n';
import { usePageConfig } from '../hooks/use-page-config';
import { Button } from '../components/ui/button';

interface ErrorPageLink {
	slug: string;
	label: string;
	url: string;
}

/**
 * The FakerPress figure in its dashed circle, drawn in the current text color.
 *
 * @param props           Props.
 * @param props.className Classes for the SVG.
 */
function FakerPressMark( { className }: { className?: string } ) {
	return (
		<svg
			viewBox="0 0 134 134"
			fill="currentColor"
			aria-hidden="true"
			focusable="false"
			className={ className }
		>
			<circle
				cx="67"
				cy="67"
				r="62"
				fill="none"
				stroke="currentColor"
				strokeWidth="4"
				strokeDasharray="9 6"
			/>
			<circle cx="66.667" cy="28.17" r="10" />
			<path
				transform="translate(22.663 110.754) scale(4.16667)"
				d="M0-14.603q0-.463 2.64-.768 2.64-.304 5.28-.384l2.641-.064q10.56.175 10.561 1.216 0 .465-1.793 1.024a31 31 0 0 1-3.584.896l-1.775.32.943 4.896q1.456 8.239.752 8.512-.272.111-.904-.703-.631-.817-1.328-2.057a97 97 0 0 1-1.352-2.496 81 81 0 0 1-1.088-2.152l-.432-.896-1.536 3.088Q6.193 1.301 5.473 1.044 5.2.821 5.265-.499q.063-1.322.368-3.344.305-2.024.648-3.912t.616-3.249l.272-1.36Q0-13.564 0-14.603"
			/>
		</svg>
	);
}

export default function ErrorPage() {
	const { data } = usePageConfig();
	const requested = ( data.requested as string ) || '';
	const settingsUrl = ( data.settingsUrl as string ) || '';
	const pages = ( data.pages as ErrorPageLink[] ) || [];

	const message = requested
		? sprintf(
				/* translators: %s: The FakerPress page slug from the URL. */
				__(
					'There is no FakerPress page called “%s”. Fake data is our thing, fake pages are not.',
					'fakerpress'
				),
				requested
		  )
		: __(
				'This FakerPress page does not exist. Fake data is our thing, fake pages are not.',
				'fakerpress'
		  );

	return (
		<div className="fp:max-w-[940px]">
			<section className="fp:overflow-hidden fp:rounded-xl fp:bg-brand-charcoal fp:text-brand-cream fp:shadow-sm">
				<div className="fp:flex fp:flex-col fp:items-center fp:gap-8 fp:px-6 fp:py-12 fp:text-center fp:sm:flex-row fp:sm:px-12 fp:sm:text-left">
					<FakerPressMark className="fp:size-28 fp:shrink-0 fp:sm:size-36" />
					<div>
						<p className="fp:text-6xl fp:font-semibold fp:leading-none fp:tracking-tight fp:text-brand-lime">
							404
						</p>
						<h1 className="fp:mt-3 fp:text-2xl fp:font-semibold fp:text-brand-cream">
							{ __( 'Page not found', 'fakerpress' ) }
						</h1>
						<p className="fp:mt-2 fp:max-w-[52ch] fp:text-base fp:text-brand-cream/85">
							{ message }
						</p>
						{ settingsUrl && (
							<Button
								asChild
								className="fp:mt-6 fp:bg-brand-lime fp:text-brand-charcoal fp:hover:bg-brand-cream fp:focus-visible:ring-brand-cream/60"
							>
								<a href={ settingsUrl }>
									{ __( 'Go to FakerPress', 'fakerpress' ) }
								</a>
							</Button>
						) }
					</div>
				</div>
				<div className="fp:h-1.5 fp:bg-brand-lime" />
			</section>

			{ pages.length > 0 && (
				<nav
					className="fp:mt-6"
					aria-label={ __( 'FakerPress pages', 'fakerpress' ) }
				>
					<h2 className="fp:text-sm fp:font-medium fp:text-muted-foreground">
						{ __( 'Or generate something real:', 'fakerpress' ) }
					</h2>
					<ul className="fp:mt-3 fp:grid fp:grid-cols-2 fp:gap-3 fp:sm:grid-cols-3">
						{ pages.map( ( page ) => (
							<li key={ page.slug }>
								<a
									href={ page.url }
									className="fp:flex fp:items-center fp:justify-between fp:rounded-lg fp:border fp:border-l-4 fp:border-l-brand-lime fp:bg-card fp:px-4 fp:py-3 fp:font-medium fp:text-foreground fp:no-underline fp:shadow-xs fp:transition-colors fp:hover:bg-brand-cream fp:focus-visible:outline-none fp:focus-visible:ring-[3px] fp:focus-visible:ring-ring/50"
								>
									{ page.label }
									<span aria-hidden="true">→</span>
								</a>
							</li>
						) ) }
					</ul>
				</nav>
			) }
		</div>
	);
}

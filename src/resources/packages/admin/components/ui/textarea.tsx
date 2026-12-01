import * as React from 'react';

import { cn } from '@fp/admin/lib/utils';

function Textarea( {
	className,
	...props
}: React.ComponentProps< 'textarea' > ) {
	return (
		<textarea
			data-slot="textarea"
			className={ cn(
				'fp:flex fp:min-h-20 fp:w-full fp:rounded-md fp:border fp:border-input fp:bg-background fp:px-2 fp:py-1.5 fp:text-sm fp:shadow-xs fp:transition-[color,box-shadow] fp:outline-none fp:placeholder:text-muted-foreground fp:disabled:cursor-not-allowed fp:disabled:opacity-50 fp:dark:bg-input/30',
				'fp:focus-visible:border-ring fp:focus-visible:ring-[3px] fp:focus-visible:ring-ring/50',
				'fp:aria-invalid:border-destructive fp:aria-invalid:ring-destructive/20 fp:dark:aria-invalid:ring-destructive/40',
				className
			) }
			{ ...props }
		/>
	);
}

export { Textarea };

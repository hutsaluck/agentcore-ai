import { forwardRef, type ButtonHTMLAttributes } from 'react'
import { Slot } from '@radix-ui/react-slot'
import { cva, type VariantProps } from 'class-variance-authority'
import { twMerge } from 'tailwind-merge'

const buttonVariants = cva('button', {
    variants: {
        variant: {
            primary: 'button-primary',
            secondary: 'button-secondary',
            ghost: 'button-ghost',
            danger: 'button-danger',
        },
    },
    defaultVariants: { variant: 'secondary' },
})

type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & VariantProps<typeof buttonVariants> & { asChild?: boolean }

export const Button = forwardRef<HTMLButtonElement, ButtonProps>(
    ({ asChild, className, variant, type = 'button', ...props }, ref) => {
        const Component = asChild ? Slot : 'button'
        return <Component ref={ref} type={asChild ? undefined : type} className={twMerge(buttonVariants({ variant }), className)} {...props} />
    },
)
Button.displayName = 'Button'

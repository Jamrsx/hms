/** A confirmation from the server, such as "password reset link sent". */
export function AuthStatus({ message }: { message?: string }) {
    return message ? (
        <p role="status" className="mb-5 text-sm font-medium text-hms-ready">
            {message}
        </p>
    ) : null;
}

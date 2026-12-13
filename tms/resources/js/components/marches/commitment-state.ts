/** The badge of a commitment's state: current stands out, upcoming outlined, ended quiet. */
export function commitmentStateVariant(state: 'upcoming' | 'current' | 'ended'): 'default' | 'outline' | 'secondary' {
    return state === 'current' ? 'default' : state === 'upcoming' ? 'outline' : 'secondary';
}

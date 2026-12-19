import React from 'react';
import './ClipLoader.css';

const ClipLoader = ({
    loading = true,
    color = '#000000',
    size = 35,
    speedMultiplier = 1,
    cssOverride = {},
    ...props
}) => {
    if (!loading) {
        return null;
    }

    return (
        <span
            {...props}
            className={`econobis-clip-loader ${props.className || ''}`.trim()}
            style={{
                width: size,
                height: size,
                borderColor: color,
                borderTopColor: color,
                borderRightColor: color,
                borderBottomColor: 'transparent',
                borderLeftColor: color,
                animationDuration: `${0.75 / speedMultiplier}s`,
                ...cssOverride,
            }}
        />
    );
};

export default ClipLoader;

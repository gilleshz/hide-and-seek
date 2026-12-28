package fr.gshz.hideandseek.core.i18n

import androidx.annotation.StringRes
import fr.gshz.hideandseek.R
import fr.gshz.hideandseek.domain.model.Compass

@StringRes
fun Compass.labelRes(): Int = when (this) {
    Compass.N -> R.string.compass_n
    Compass.NE -> R.string.compass_ne
    Compass.E -> R.string.compass_e
    Compass.SE -> R.string.compass_se
    Compass.S -> R.string.compass_s
    Compass.SW -> R.string.compass_sw
    Compass.W -> R.string.compass_w
    Compass.NW -> R.string.compass_nw
}

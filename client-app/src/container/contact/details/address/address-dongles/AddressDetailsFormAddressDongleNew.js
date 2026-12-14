import React, { Component } from 'react';
import { connect } from 'react-redux';

import { setError } from '../../../../../actions/general/ErrorActions';
import AddressDongleAPI from '../../../../../api/contact/AddressDongleAPI';
import { newStateAddressDongle } from '../../../../../actions/contact/ContactDetailsActions';
import InputText from '../../../../../components/form/InputText';
import ButtonText from '../../../../../components/button/ButtonText';
import InputSelect from '../../../../../components/form/InputSelect';
import Panel from '../../../../../components/panel/Panel';
import PanelBody from '../../../../../components/panel/PanelBody';
import InputDate from '../../../../../components/form/InputDate';
import validator from 'validator';
import moment from 'moment/moment';
moment.locale('nl');

class AddressDetailsFormAddressDongleNew extends Component {
    constructor(props) {
        super(props);

        this.state = {
            addressDongle: {
                addressId: this.props.addressId,
                typeReadOutId: '',
                dateSigned: '',
                macNumber: '',
                dateStart: '',
                typeDongleId: '',
                dateEnd: '',
                dateDelivery: '',
                dateReturn: '',
                energyId: '',
            },
            errors: {
                typeReadOutId: false,
                dateEnd: false,
                dateReturn: false,
            },
        };

        this.handleInputChangeDate = this.handleInputChangeDate.bind(this);
    }

    handleInputChange = event => {
        const target = event.target;
        const value = target.type === 'checkbox' ? target.checked : target.value;
        const name = target.name;

        this.setState({
            ...this.state,
            addressDongle: {
                ...this.state.addressDongle,
                [name]: value,
            },
        });
    };

    handleInputChangeReadOutId = event => {
        const target = event.target;
        const value = target.type === 'checkbox' ? target.checked : target.value;
        const name = target.name;

        this.setState({
            ...this.state,
            addressDongle: {
                ...this.state.addressDongle,
                [name]: value,
                typeDongleId: '',
            },
        });
    };

    handleInputChangeDate(value, name) {
        this.setState({
            ...this.state,
            addressDongle: {
                ...this.state.addressDongle,
                [name]: value,
            },
        });
    }

    handleSubmit = event => {
        event.preventDefault();

        const { addressDongle } = this.state;

        let errors = {};
        let hasErrors = false;

        if (validator.isEmpty(addressDongle.typeReadOutId + '')) {
            errors.typeReadOutId = true;
            hasErrors = true;
        }

        if (
            addressDongle.dateStart &&
            addressDongle.dateEnd &&
            moment(addressDongle.dateEnd).isBefore(moment(addressDongle.dateStart), 'day')
        ) {
            errors.dateEnd = true;
            hasErrors = true;
        }

        if (
            addressDongle.dateDelivery &&
            addressDongle.dateReturn &&
            moment(addressDongle.dateReturn).isBefore(moment(addressDongle.dateDelivery), 'day')
        ) {
            errors.dateReturn = true;
            hasErrors = true;
        }

        this.setState({ ...this.state, errors: errors });

        // If no errors send form
        if (!hasErrors) {
            this.doNewAddressDongle(addressDongle);
        }
    };

    doNewAddressDongle = addressDongle => {
        AddressDongleAPI.newAddressDongle(addressDongle)
            .then(payload => {
                this.props.newStateAddressDongle(payload.data.addressDongle);
                this.props.toggleShowNewDongle();
            })
            .catch(error => {
                if (error.response) {
                    this.props.setError(error.response.status, error.response.data.message);
                } else {
                    console.log(error);
                }
            });
    };

    render() {
        const {
            typeReadOutId,
            dateSigned,
            macNumber,
            dateStart,
            typeDongleId,
            dateEnd,
            dateDelivery,
            dateReturn,
            energyId,
        } = this.state.addressDongle;

        const typesDongle = this.props.typesDongle.filter(typeDongle => typeDongle.typeReadOutId == typeReadOutId);

        const typeReadOut = this.props.typesReadOut.find(typeReadOut => typeReadOut.id == typeReadOutId);
        const macNumberLabel = typeReadOut && typeReadOut.name === 'P4' ? 'Meternummer' : 'Mac nummer';

        return (
            <form className="form-horizontal" onSubmit={this.handleSubmit}>
                <Panel className={'panel-grey'}>
                    <PanelBody>
                        <div className="row"></div>

                        <div className="row">
                            <InputSelect
                                label={'Type uitlezing'}
                                id="typeReadOutId"
                                name={'typeReadOutId'}
                                options={this.props.typesReadOut}
                                value={typeReadOutId}
                                required={'required'}
                                onChangeAction={this.handleInputChangeReadOutId}
                                error={this.state.errors.typeReadOutId}
                            />
                            <InputDate
                                label={'Datum ondertekening'}
                                id={'dateSigned'}
                                name={'dateSigned'}
                                value={dateSigned}
                                onChangeAction={this.handleInputChangeDate}
                            />
                        </div>

                        <div className="row">
                            <InputText
                                label={macNumberLabel}
                                name="macNumber"
                                value={macNumber}
                                onChangeAction={this.handleInputChange}
                            />
                            <InputDate
                                label={'Start datum'}
                                name="dateStart"
                                value={dateStart}
                                onChangeAction={this.handleInputChangeDate}
                            />
                        </div>

                        <div className="row">
                            {typesDongle != '' ? (
                                <InputSelect
                                    label={'Type dongel'}
                                    id="typeDongleId"
                                    name={'typeDongleId'}
                                    options={typesDongle}
                                    value={typeDongleId}
                                    onChangeAction={this.handleInputChange}
                                />
                            ) : (
                                <div className="form-group col-sm-6 ">&nbsp;</div>
                            )}
                            <InputDate
                                label={'Eind datum'}
                                name="dateEnd"
                                value={dateEnd}
                                onChangeAction={this.handleInputChangeDate}
                                error={this.state.errors.dateEnd}
                                errorMessage={'Eind datum mag niet voor start datum liggen.'}
                            />
                        </div>

                        <div className="row">
                            <InputDate
                                label={'Datum uitlevering'}
                                name="dateDelivery"
                                value={dateDelivery}
                                onChangeAction={this.handleInputChangeDate}
                            />
                            <InputDate
                                label={'Datum retour'}
                                name="dateReturn"
                                value={dateReturn}
                                onChangeAction={this.handleInputChangeDate}
                                error={this.state.errors.dateReturn}
                                errorMessage={'Datum retour mag niet voor datum uitlevering liggen.'}
                            />
                        </div>

                        <div className="row">
                            <InputText
                                label="Koppeling Energie ID"
                                name="energyId"
                                value={energyId}
                                onChangeAction={this.handleInputChange}
                            />
                        </div>
                        <div className="pull-right btn-group" role="group">
                            <ButtonText
                                buttonClassName={'btn-default'}
                                buttonText={'Annuleren'}
                                onClickAction={this.props.toggleShowNewDongle}
                            />
                            <ButtonText
                                buttonText={'Opslaan'}
                                onClickAction={this.handleSubmit}
                                type={'submit'}
                                value={'Submit'}
                            />
                        </div>
                    </PanelBody>
                </Panel>
            </form>
        );
    }
}

const mapStateToProps = state => {
    return {
        typesReadOut: state.systemData.dongleTypeReadOuts,
        typesDongle: state.systemData.dongleTypeDongles,
    };
};

const mapDispatchToProps = dispatch => ({
    newStateAddressDongle: addressDongle => {
        dispatch(newStateAddressDongle(addressDongle));
    },
    setError: (http_code, message) => {
        dispatch(setError(http_code, message));
    },
});

export default connect(mapStateToProps, mapDispatchToProps)(AddressDetailsFormAddressDongleNew);
